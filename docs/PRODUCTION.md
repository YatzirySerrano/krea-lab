# Producción, recetas, maquinaria y costeo — KREA LAB

Documento **vinculante** previo a la implementación de los módulos de producción e inventario
(2026-12-02). Complementa `docs/FINANCIAL_RULES.md` (fuentes de verdad, periodos, inmutabilidad) y
respeta `docs/ARCHITECTURE.md`:

- Importes en centavos `BIGINT` (`_centavos`); tarifas unitarias `DECIMAL(18,6)` con `BCMath\Number`,
  nombradas `<concepto>_centavos_por_<unidad>` (p. ej. `costo_centavos_por_gramo`).
- Cantidades físicas `DECIMAL(14,4)`; tiempos en **minutos** `DECIMAL(14,4)`.
- Ningún valor real (precios de material, tarifa eléctrica, sueldos, vida útil) se programa: todo es
  configurable desde el ERP. Los números de este documento son **ilustrativos**.

---

## 1. Órdenes de producción

Una orden de producción (OP) fabrica una cantidad de un producto con una versión de receta fija.

| Origen (`origen`) | Vínculo                               | Resultado                                                  |
| ----------------- | ------------------------------------- | ---------------------------------------------------------- |
| `linea_pedido`    | `linea_pedido_id` obligatorio         | Producto terminado reservado para esa línea                |
| `stock`           | sin pedido                            | Entrada a inventario disponible                            |
| `muestra`         | opcional `cliente_id`/`cotizacion_id` | Consumo cargado a gasto categoría `muestras` (no es venta) |
| `retrabajo`       | `orden_origen_id`                     | Reproceso de piezas rechazadas                             |

### 1.1 Idempotencia: una línea, una orden

- Columnas `linea_pedido_id` + `numero_division` (por defecto `1`) con **índice único compuesto**.
  Crear la OP de una línea siempre usa la división 1; un segundo intento (doble clic, job reintentado,
  webhook duplicado) choca con el índice y la Action devuelve la OP existente.
- **Dividir** una OP (p. ej. 50 llaveros en dos máquinas) es una acción explícita
  (`produccion.ordenes.dividir`) que crea divisiones 2..n y reduce la cantidad de la original.
  Invariante: Σ cantidades de OP no canceladas de una línea ≤ cantidad de la línea.
- La creación ocurre dentro de una transacción con `lockForUpdate` sobre la línea de pedido.
- Las OP de `stock`/`muestra` tienen `linea_pedido_id` NULL (el índice único no las limita).

### 1.2 Máquina de estados

```
borrador ──► planificada ──► en_cola ──► en_proceso ──► control_calidad ──► terminada
   │              │             │           │  ▲               │
   │              │             │           ▼  │               ▼
   │              │             │         pausada      rechazada ──► (OP de retrabajo)
   ▼              ▼             ▼           ▼
cancelada ◄───────┴─────────────┴───────────┘
```

| Desde                                | Hacia                                | Condición / efecto                                                                              |
| ------------------------------------ | ------------------------------------ | ----------------------------------------------------------------------------------------------- |
| `borrador`                           | `planificada`                        | Tiene versión de receta activa; se congela `version_receta_id` y se calculan consumos estimados |
| `planificada`                        | `en_cola`                            | Reservas de material confirmadas (o faltante autorizado); máquina asignada                      |
| `en_cola`                            | `en_proceso`                         | Se registra `iniciada_en`, operador y máquina; se emiten consumos (§3)                          |
| `en_proceso`                         | `pausada` / `pausada` → `en_proceso` | Motivo obligatorio (falla, falta material, cambio de turno)                                     |
| `en_proceso`                         | `control_calidad`                    | Se capturan unidades producidas y consumo real                                                  |
| `control_calidad`                    | `terminada`                          | Unidades aprobadas > 0; entrada de producto terminado; costo real calculado                     |
| `control_calidad`                    | `rechazada`                          | Todas las unidades rechazadas; merma; puede generar OP de `retrabajo`                           |
| `borrador`, `planificada`, `en_cola` | `cancelada`                          | Libera reservas; sin consumos                                                                   |
| `en_proceso`, `pausada`              | `cancelada`                          | Permiso `produccion.ordenes.cancelar_en_proceso`; el material consumido se registra como merma  |

- `terminada`, `rechazada` y `cancelada` son finales. Cualquier otra transición se rechaza.
- Las transiciones viven en un enum `EstadoOrdenProduccion` con método `puedeTransicionarA()` y se
  ejecutan solo por Actions; cada una se registra en `eventos_orden_produccion` y en auditoría.
- Terminado parcial (aprobadas < planeadas): la OP termina con lo aprobado; lo rechazado es merma;
  si la línea de pedido quedó incompleta se crea explícitamente una división nueva.

## 2. Recetas (lista de materiales) con versiones

- `recetas`: una por producto (o variante) fabricable.
- `versiones_receta`: `numero`, `estado` (`borrador`, `activa`, `archivada`), `vigente_desde`.
  **Una versión activa o usada por alguna OP es inmutable.** Cambiar la receta = crear versión nueva
  (copia editable), activarla y archivar la anterior. Así el histórico de OP y costos se conserva.
- `componentes_receta` (por versión): `tipo` (`material`, `empaque`, `insumo`), `articulo_inventario_id`,
  `cantidad` por unidad producida, `unidad` (`g`, `kg`, `ml`, `m`, `cm2`, `pieza`), `merma_porcentaje`
  `DECIMAL(9,6)`.
- `operaciones_receta` (por versión): `secuencia`, `tipo_maquina` (`impresora_fdm`, `impresora_resina`,
  `laser_co2`, `laser_fibra`, `manual`…), `maquina_id` preferida (opcional), `minutos_maquina` por
  lote, `unidades_por_lote`, `minutos_preparacion`, `minutos_mano_obra`.
- Un producto vendible sin receta activa no puede pasar a `planificada`.
- Conversión de unidades en un único servicio (`ConvertidorUnidades`); se prohíbe mezclar unidades
  sin conversión definida (p. ej. `pieza` ↔ `g` requiere factor del artículo).

## 3. Consumo estimado vs real e integración con inventario

### 3.1 Reservas

- Al **confirmar** un pedido con productos fabricados: se reservan los componentes de la versión
  activa (`reservas_inventario`). Productos de stock reservan el producto terminado.
- `disponible = existencia − Σ reservas activas`. Reservar más que lo disponible requiere permiso y
  deja la OP marcada con faltante.
- Al planificar la OP las reservas del pedido se transfieren a la OP; al cancelar se liberan.
  Pagos pendientes que expiran (tienda/SPEI) liberan reservas por nuestra regla de vencimiento
  (`docs/OPENPAY.md` §4.2), no por la de Openpay.

### 3.2 Movimientos

Todo cambio de existencias es un `movimiento_inventario` inmutable (reversa en lugar de edición) con
`clave_idempotencia` única:

| Evento                           | Movimiento                                                                     | Clave                             |
| -------------------------------- | ------------------------------------------------------------------------------ | --------------------------------- |
| Inicio de OP                     | `consumo_produccion` por componente (cantidad estimada)                        | `op:{id}:consumo:{componente_id}` |
| Ajuste al cierre                 | `ajuste_consumo_produccion` (real − estimado; positivo o negativo)             | `op:{id}:ajuste:{componente_id}`  |
| Terminación                      | `entrada_producto_terminado` (unidades aprobadas, al costo capitalizable §6.1) | `op:{id}:entrada`                 |
| Rechazo / cancelación en proceso | `merma`                                                                        | `op:{id}:merma:{n}`               |
| Entrega de la venta              | `salida_venta` (costo de ventas)                                               | `venta:{id}:linea:{linea_id}`     |

- `consumos_orden_produccion` guarda por componente: `cantidad_estimada`, `cantidad_real`,
  `costo_unitario_centavos` (`DECIMAL(18,6)`, CPP al momento del consumo) y `costo_total_centavos`.
- La cantidad estimada = cantidad × unidades planeadas × (1 + merma%) de la versión congelada.
- Existencias negativas **no se permiten** (rompen el costo promedio).

## 4. Maquinaria y mantenimiento

Independiente de cualquier API de máquina: los datos se capturan manualmente o desde OP; una
integración futura solo será otra `fuente` de los mismos registros.

- `maquinas`: `nombre`, `tipo_maquina`, `marca`, `modelo`, `numero_serie`, `estado` (`operativa`,
  `en_mantenimiento`, `fuera_de_servicio`, `baja`), `costo_adquisicion_centavos`,
  `valor_residual_centavos`, `vida_util_horas` (`DECIMAL(14,4)`), `potencia_kw` `DECIMAL(18,6)`,
  `factor_uso_potencia` `DECIMAL(9,6)`, `horometro_inicial_horas`, `fecha_alta`.
- `registros_uso_maquina`: `maquina_id`, `orden_produccion_id` (nullable), `inicio`, `fin`, `minutos`,
  `fuente` (`orden_produccion`, `manual`, `api`). Horómetro = inicial + Σ minutos/60.
- `planes_mantenimiento`: `maquina_id`, `tipo` = preventivo, `descripcion`, `cada_horas` y/o
  `cada_dias`, `aviso_anticipado_porcentaje`.
- `mantenimientos_maquina`: `maquina_id`, `plan_mantenimiento_id` (nullable), `tipo` (`preventivo`,
  `correctivo`), `estado` (`programado`, `en_curso`, `completado`, `cancelado`), `horometro_horas`,
  `inicio`, `fin`, `costo_refacciones_centavos`, `costo_servicio_centavos`, `documento_saldo_id`
  (gasto real en finanzas, nullable), `notas`.
- Alerta preventiva cuando `horas_desde_ultimo ≥ cada_horas × (1 − aviso%)` o por días; comando
  programado diario genera/actualiza alertas (sin duplicar: una alerta abierta por plan).
- Una máquina `en_mantenimiento`/`fuera_de_servicio` no acepta OP nuevas en `en_proceso`. Un
  correctivo abierto durante una OP la pasa a `pausada`.

## 5. Modelo de costos (costo estándar)

Todas las tarifas son configurables (`tarifas_costeo` con vigencia, o columnas de `maquinas`).
Cálculo con BCMath a escala ≥ 6; **se redondea half-up a centavo solo al total de cada componente
de costo de la OP** (no por unidad intermedia). Costo unitario = total / unidades, mostrado con 2
decimales de centavo cuando se requiera precisión.

### 5.1 Fórmulas

```
material  = Σ cantidad_por_unidad × unidades × (1 + merma%) × costo_centavos_por_unidad (CPP)
  por área (láser):  costo_centavos_por_cm2 = costo_lamina_centavos / (largo_cm × ancho_cm × aprovechamiento%)
máquina   = horas × tarifa_maquina_centavos_por_hora
  tarifa_maquina = depreciación + energía + mantenimiento
  depreciación_por_hora  = (costo_adquisicion − valor_residual) / vida_util_horas
  energía_por_hora       = potencia_kw × factor_uso_potencia × tarifa_centavos_por_kwh
  mantenimiento_por_hora = presupuesto_mantenimiento_anual_centavos / horas_uso_anuales_esperadas
mano_obra = (minutos_mano_obra + minutos_preparacion) / 60 × tarifa_mano_obra_centavos_por_hora
empaque   = Σ componentes tipo empaque × CPP
insumos   = Σ componentes tipo insumo × CPP   (cinta, pegamento, gas, limpieza…)
indirectos = (material + máquina + mano_obra) × indirectos%   o   horas_maquina × tarifa_indirectos_por_hora
costo_produccion = material + máquina + mano_obra + empaque + insumos + indirectos
costo_unitario   = costo_produccion / unidades_aprobadas          (la merma de piezas encarece las buenas)
comision_pasarela_estimada = precio × comision% + comision_fija   (+ impuesto sobre comisión si aplica)
costo_total_estimado_venta = costo_unitario × cantidad + comision_pasarela_estimada + envío absorbido
```

La comisión de pasarela es una **estimación para fijar precios**; la real se registra al conciliar
(`docs/FINANCIAL_RULES.md` §6) y nunca se duplica en costos de producción.

### 5.2 Ejemplo ilustrativo (no son valores reales)

Pieza FDM, 1 unidad: 120 g de filamento a CPP 0.350000 centavos/g, merma 5 %; 3 h de máquina;
15 min de mano de obra; empaque 800 centavos; indirectos 10 %.
Máquina: costo 1 500 000, residual 150 000, vida 5 000 h → 270.000000 c/h; 0.12 kW × 0.8 ×
tarifa 300.000000 c/kWh → 28.800000 c/h; mantenimiento 40 000 / 1 000 h → 40.000000 c/h;
tarifa = 338.800000 c/h. Mano de obra 6 000.000000 c/h.

- material = 120 × 1.05 × 0.35 = 44.1 → **44**
- máquina = 3 × 338.8 = **1 016** (1 016.4)
- mano_obra = 0.25 × 6 000 = **1 500**
- empaque = **800**
- indirectos = (44.1 + 1 016.4 + 1 500) × 0.10 = 256.05 → **256**
- costo_produccion = **3 616 centavos ($36.16)**

### 5.3 Relación con finanzas (evitar doble conteo)

- El costo estándar completo es **gerencial**: sirve para precios, margen por producto y varianzas.
- En el estado de resultados la electricidad, sueldos, mantenimiento y depreciación aparecen **una
  sola vez** como gastos reales (documentos por pagar; la depreciación como cálculo gerencial,
  `docs/FINANCIAL_RULES.md` §2.2). Por eso el inventario de producto terminado
  se valúa solo con lo **capitalizable**: material + empaque + insumos inventariados. Máquina, mano de
  obra e indirectos **no** entran al costo de inventario ni al costo de ventas contable.
- Reportes de "margen de contribución estándar" (con costo completo) y "utilidad bruta" (con costo
  capitalizable) se etiquetan distinto y no se mezclan.

## 6. Varianzas estimado vs real

```
varianza_cantidad_material = (cantidad_real − cantidad_estimada) × costo_estimado_unitario
varianza_precio_material   = (costo_real_unitario − costo_estimado_unitario) × cantidad_real
varianza_tiempo_maquina    = (minutos_reales − minutos_estimados) / 60 × tarifa_maquina
varianza_mano_obra         = (minutos_reales − minutos_estimados) / 60 × tarifa_mano_obra
varianza_rendimiento       = (unidades_planeadas − unidades_aprobadas) × costo_unitario_estimado
```

- Positivo = desfavorable. Se guarda la instantánea estimada en la OP al planificar
  (`costo_estimado_*_centavos`) y la real al terminar (`costo_real_*_centavos`); nunca se recalcula la
  estimada con tarifas nuevas.
- Alerta cuando |varianza total| supere un umbral configurable (% o centavos) por tipo de producto.

### 6.1 Costo capitalizable de la entrada

`costo_entrada_producto_terminado = Σ costo real de material + empaque + insumos consumidos (incluida
merma normal) / unidades_aprobadas`. La merma anormal (rechazo total, cancelación) va a gasto
categoría `mermas` en la fecha del movimiento.

## 7. Valuación de inventario

**Recomendación: costo promedio ponderado móvil (CPP)** por artículo (y por almacén si hay varios).

```
nuevo_cpp = (existencia × cpp_actual + cantidad_entrada × costo_unitario_entrada)
            / (existencia + cantidad_entrada)
```

- Se recalcula en cada entrada (compra, producto terminado, devolución revendible); las salidas
  usan el CPP vigente y no lo cambian. Guardado en `DECIMAL(18,6)` centavos por unidad base.
- Motivos: sencillo, aceptado para gestión, suaviza variaciones de precio de filamento/resina,
  no exige seguimiento de capas como PEPS.
- Limitaciones: (1) no refleja el costo específico de un lote (los lotes se registran solo para
  trazabilidad de color/calidad, no para valuación); (2) correcciones tardías del costo de una
  compra no revalúan consumos pasados: se ajustan con un movimiento de ajuste en el periodo abierto;
  (3) exige procesar movimientos en orden y bloquear la fila del artículo (`lockForUpdate`);
  (4) existencias negativas lo corrompen, por eso se prohíben; (5) en periodos cerrados no se
  recalcula nada.

## 8. Tablas propuestas

Todas con `id`, timestamps y `creado_por` (FK `users`, `restrictOnDelete`). Registros con historial
(OP, consumos, movimientos, mantenimientos) **nunca** se borran: `restrictOnDelete`, cancelación por
estado. Catálogos se desactivan (`activo`) en lugar de borrarse.

| Tabla                       | Columnas clave                                                                                                                                                                                                                                                                                                                       | FK / borrado                                                                                                 |
| --------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------ |
| `recetas`                   | `producto_id`, `nombre`, `activa`                                                                                                                                                                                                                                                                                                    | `producto_id` restrict                                                                                       |
| `versiones_receta`          | `receta_id`, `numero` (único con receta), `estado`, `vigente_desde`, `notas`                                                                                                                                                                                                                                                         | `receta_id` restrict                                                                                         |
| `componentes_receta`        | `version_receta_id`, `tipo`, `articulo_inventario_id`, `cantidad`, `unidad`, `merma_porcentaje`                                                                                                                                                                                                                                      | versión **cascade solo mientras sea borrador** (la Action impide borrar versiones usadas); artículo restrict |
| `operaciones_receta`        | `version_receta_id`, `secuencia`, `tipo_maquina`, `maquina_id`, `minutos_maquina`, `unidades_por_lote`, `minutos_preparacion`, `minutos_mano_obra`                                                                                                                                                                                   | igual que componentes; `maquina_id` restrict (las máquinas se dan de baja, no se borran)                     |
| `ordenes_produccion`        | `folio` (único), `origen`, `linea_pedido_id`, `numero_division`, `orden_origen_id`, `producto_id`, `version_receta_id`, `cantidad_planeada`, `cantidad_aprobada`, `cantidad_rechazada`, `estado`, `maquina_id`, `prioridad`, `fecha_compromiso`, `iniciada_en`, `terminada_en`, `costo_estimado_*_centavos`, `costo_real_*_centavos` | único (`linea_pedido_id`, `numero_division`); todas restrict                                                 |
| `eventos_orden_produccion`  | `orden_produccion_id`, `estado_anterior`, `estado_nuevo`, `motivo`, `usuario_id`, `ocurrio_en`                                                                                                                                                                                                                                       | restrict; inmutable                                                                                          |
| `consumos_orden_produccion` | `orden_produccion_id`, `componente_receta_id`, `articulo_inventario_id`, `cantidad_estimada`, `cantidad_real`, `costo_unitario_centavos` (18,6), `costo_total_centavos`                                                                                                                                                              | restrict                                                                                                     |
| `reservas_inventario`       | `articulo_inventario_id`, `almacen_id`, `cantidad`, `reservable_type/id` (línea de pedido u OP), `estado` (`activa`, `consumida`, `liberada`), `vence_en`                                                                                                                                                                            | restrict                                                                                                     |
| `movimientos_inventario`    | `articulo_inventario_id`, `almacen_id`, `tipo`, `cantidad` (con signo), `costo_unitario_centavos` (18,6), `costo_total_centavos`, `cpp_resultante` (18,6), `origen_type/id`, `clave_idempotencia` (única), `periodo_financiero_id`, `revierte_a_id`                                                                                  | restrict; inmutable                                                                                          |
| `maquinas`                  | §4                                                                                                                                                                                                                                                                                                                                   | restrict (se dan de baja)                                                                                    |
| `registros_uso_maquina`     | `maquina_id`, `orden_produccion_id`, `inicio`, `fin`, `minutos`, `fuente`                                                                                                                                                                                                                                                            | restrict                                                                                                     |
| `planes_mantenimiento`      | `maquina_id`, `descripcion`, `cada_horas`, `cada_dias`, `aviso_anticipado_porcentaje`, `activo`                                                                                                                                                                                                                                      | restrict                                                                                                     |
| `mantenimientos_maquina`    | §4                                                                                                                                                                                                                                                                                                                                   | restrict; `documento_saldo_id` restrict                                                                      |
| `alertas_mantenimiento`     | `plan_mantenimiento_id`, `maquina_id`, `motivo`, `estado` (`abierta`, `atendida`, `descartada`), `atendida_por`                                                                                                                                                                                                                      | restrict                                                                                                     |
| `tarifas_costeo`            | `clave` (`energia_kwh`, `mano_obra_hora`, `indirectos_porcentaje`, `indirectos_hora`, `comision_pasarela_porcentaje`, `comision_pasarela_fija`…), `valor` (18,6), `vigente_desde`, `vigente_hasta`                                                                                                                                   | sin FK; nunca se editan valores pasados, se crea vigencia nueva                                              |

Permisos previstos: `produccion.ordenes.consultar`, `produccion.ordenes.crear`,
`produccion.ordenes.operar` (cambiar estado), `produccion.ordenes.dividir`,
`produccion.ordenes.cancelar_en_proceso` (sensible), `produccion.recetas.editar`,
`produccion.recetas.activar` (sensible), `produccion.maquinas.administrar`,
`produccion.costos.consultar`, `produccion.tarifas.editar` (sensible).

## 9. Pruebas obligatorias

1. Crear la OP de una línea dos veces (incluso concurrente) devuelve la misma OP; dividir exige permiso y respeta Σ cantidades.
2. Cada transición válida funciona y toda transición no listada se rechaza; estados finales no cambian.
3. Planificar congela la versión de receta; editar una versión activa o usada falla; nueva versión no altera OP previas.
4. Confirmar pedido reserva componentes; cancelar libera; disponible = existencia − reservas.
5. Inicio de OP emite consumos una sola vez (reintento de job no duplica por `clave_idempotencia`).
6. Cierre con consumo real distinto genera ajuste correcto; entrada de producto terminado al costo capitalizable.
7. Rechazo y cancelación en proceso registran merma; existencias negativas se rechazan.
8. CPP: secuencia de entradas/salidas produce el promedio esperado con BCMath (sin floats).
9. Costo estándar reproduce el ejemplo de §5.2 al centavo; redondeo half-up solo en totales por componente.
10. Varianzas calculadas con la instantánea estimada aunque cambien las tarifas después.
11. Horómetro y alertas preventivas por horas y por días, sin alertas duplicadas; máquina en mantenimiento no inicia OP.
12. Movimientos de inventario en un periodo cerrado se rechazan.
13. Costo de máquina/mano de obra no aparece en el costo de ventas contable (sin doble conteo con gastos).

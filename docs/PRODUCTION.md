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

| Desde                                | Hacia                                | Condición / efecto                                                                                            |
| ------------------------------------ | ------------------------------------ | ------------------------------------------------------------------------------------------------------------- |
| `borrador`                           | `planificada`                        | Tiene versión de receta activa; se congela `version_receta_id` y se calculan consumos estimados               |
| `planificada`                        | `en_cola`                            | Material apartado en `reservas_inventario` (todo o nada, sin faltante autorizado); máquina asignada           |
| `en_cola`                            | `en_proceso`                         | Se registra `iniciada_en`, operador y máquina; los consumos (§3) consumen las reservas; el sobrante se libera |
| `en_proceso`                         | `pausada` / `pausada` → `en_proceso` | Motivo obligatorio (falla, falta material, cambio de turno)                                                   |
| `en_proceso`                         | `control_calidad`                    | Se capturan unidades producidas y consumo real                                                                |
| `control_calidad`                    | `terminada`                          | Unidades aprobadas > 0; entrada de producto terminado; costo real calculado                                   |
| `control_calidad`                    | `rechazada`                          | Todas las unidades rechazadas; merma; puede generar OP de `retrabajo`                                         |
| `borrador`, `planificada`, `en_cola` | `cancelada`                          | Libera las reservas de material (solo `en_cola` las tiene); sin consumos                                      |
| `en_proceso`, `pausada`              | `cancelada`                          | Permiso `produccion.ordenes.cancelar_en_proceso`; el material consumido se registra como merma                |

- `terminada`, `rechazada` y `cancelada` son finales. Cualquier otra transición se rechaza.
- Las transiciones viven en un enum `EstadoOrdenProduccion` con método `puedeTransicionarA()` y se
  ejecutan solo por Actions; cada una se registra en `eventos_orden_produccion` y en auditoría.
- Terminado parcial (aprobadas < planeadas): la OP termina con lo aprobado; lo rechazado es merma;
  si la línea de pedido quedó incompleta se crea explícitamente una división nueva.

## 2. Recetas (lista de materiales) con versiones

> Implementado en el bloque 4 (ver §10). Los nombres de esta sección son los definitivos.

- `recetas`: una por producto o por variante fabricable (`variante_producto_id` nullable = receta
  general del producto). Solo una receta activa por producto/variante. Se desactiva (`activo`), no se
  borra. `Receta::paraVariante()` resuelve primero la receta de la variante y, si no hay, la general.
- `versiones_receta`: `numero` (único por receta), `estado` (`borrador`, `activa`, `retirada`),
  `vigente_desde`, `retirada_en`, `primer_uso_en`, `activada_por`.
  **Una versión activa, retirada o usada por alguna OP es inmutable** (guardas en el modelo y en la
  Action; solo cambian las columnas de ciclo de vida). Cambiar la receta = crear versión nueva
  (copia editable de cualquier versión), activarla (retira automáticamente la anterior). Así el
  histórico de OP y costos se conserva. Solo se elimina un borrador nunca usado.
  El bloque de OP debe llamar `VersionReceta::marcarUsada()` al planificar (idempotente).
- `componentes_receta` (por versión): `tipo` (`material`, `empaque`, `insumo`), `articulo_inventario_id`,
  `cantidad` `DECIMAL(14,4)` por unidad producida, `unidad_medida_id` (catálogo `unidades_medida`, debe
  ser de la misma magnitud que la unidad del artículo), `merma_porcentaje` `DECIMAL(9,6)` nullable
  (null = se aplica la tarifa general `merma_porcentaje`), `orden`.
- `operaciones_receta` (por versión): `secuencia`, `nombre`, `tipo_maquina_id` (catálogo
  `tipos_maquina`; null = operación manual), `maquina_id` preferida (opcional, del mismo tipo),
  `minutos_maquina` por lote, `unidades_por_lote`, `minutos_preparacion` y `minutos_mano_obra` por lote.
  Minutos de máquina > 0 exigen tipo de máquina; para costearlos hace falta una máquina concreta.
- Un producto vendible sin receta activa no puede pasar a `planificada` (regla para el bloque de OP).
- Conversión de unidades en un único servicio (`App\Services\Costeo\ConvertidorUnidades`, por
  `factor_base` de la misma magnitud); se prohíbe mezclar magnitudes (p. ej. `pieza` ↔ `g`).

## 3. Consumo estimado vs real e integración con inventario

### 3.1 Reservas

Implementado (ola 3, corrección de inventario):

- **Liberar** una OP aparta el material estimado de cada consumo con `ServicioInventario::reservarParaOrden`
  (`reservas_inventario.orden_produccion_id`, estado `confirmada`, sin vencimiento), con el artículo y las filas de
  existencias bloqueados. `disponible = Σ max(0, existencia − reservado)` de las filas asignables del almacén de la
  OP (todas sus ubicaciones y lotes no vencidos), así que descuenta lo reservado por pedidos de la tienda y por otras
  OP. Si un componente no alcanza, la OP no se libera y no se aparta nada (se informan todos los faltantes). No hay
  «faltante autorizado».
- **Iniciar** consume las reservas de la OP (`registrarSalidaRepartida(..., consumeReservasDe: $orden)`) y libera el
  sobrante (redondeos u OP liberadas antes de existir las reservas).
- **Cancelar** antes de iniciar libera las reservas (`liberarReservasDeOrden`).
- Las salidas que no son de la OP (venta, mostrador, transferencia, consumo de otra OP) solo usan lo no reservado;
  las bajas físicas (merma, ajuste negativo, producto dañado) no se bloquean por reservas.
- Pendiente: reservar componentes al **confirmar** un pedido con productos fabricados y transferir esas reservas a
  la OP al planificar. Pagos pendientes que expiran (tienda/SPEI) liberan reservas por nuestra regla de vencimiento
  (`docs/OPENPAY.md` §4.2), no por la de Openpay.

### 3.2 Movimientos

Todo cambio de existencias es un `movimiento_inventario` inmutable (reversa en lugar de edición) con
`clave_idempotencia` única:

| Evento                           | Movimiento                                                                     | Clave                                             |
| -------------------------------- | ------------------------------------------------------------------------------ | ------------------------------------------------- |
| Inicio de OP                     | `consumo_produccion` por componente (cantidad estimada)                        | `op:{id}:consumo:{componente_id}`, piezas `:p{n}` |
| Ajuste al cierre                 | `ajuste_consumo_produccion` (real − estimado; positivo o negativo)             | `op:{id}:ajuste:{componente_id}`                  |
| Terminación                      | `entrada_producto_terminado` (unidades aprobadas, al costo capitalizable §6.1) | `op:{id}:entrada`                                 |
| Rechazo / cancelación en proceso | `merma`                                                                        | `op:{id}:merma:{n}`                               |
| Entrega de la venta              | `salida_venta` (costo de ventas)                                               | `venta:{id}:linea:{linea_id}`                     |

- `consumos_orden_produccion` guarda por componente: `cantidad_estimada`, `cantidad_real`,
  `costo_unitario_centavos` (`DECIMAL(18,6)`, CPP al momento del consumo) y `costo_total_centavos`.
- La cantidad estimada = cantidad × unidades planeadas × (1 + merma%) de la versión congelada.
- Existencias negativas **no se permiten** (rompen el costo promedio).
- **Asignación por ubicación y lote**: cada consumo o ajuste de más se reparte entre las filas del almacén
  (`registrarSalidaRepartida`): primero las filas con reservas de la OP, después FEFO (lote con caducidad más
  próxima; los vencidos no se usan; dentro del lote, la fila sin ubicación y luego las ubicaciones). Cada fila es un
  movimiento con su ubicación y lote; la primera pieza lleva la clave de la tabla y las demás `{clave}:p{n}`. Así un
  material recibido en un estante o con control de lotes se consume sin indicar nada a mano.
- **Reintegros** (sobrante al registrar el consumo real, cancelación en proceso) vuelven a las filas de las que salió
  el material (`reintegrarEnOrigen`, de la más reciente a la más antigua), y la merma de lo no recuperable sale de
  esas mismas filas.

## 4. Maquinaria y mantenimiento

> Implementado en el bloque 4 (ver §10). Independiente de cualquier API de máquina: los datos se
> capturan manualmente o desde OP; una integración futura solo será otra `fuente` de los mismos registros.

- `tipos_maquina` (catálogo administrable: `clave`, `nombre`, `activo`). El seeder solo crea tipos
  técnicos genéricos (`impresora_fdm`, `impresora_resina`, `laser_co2`, `laser_fibra`, `auxiliar`,
  `herramienta`).
- `maquinas`: `codigo` (único), `nombre`, `tipo_maquina_id`, `marca`, `modelo`, `numero_serie`,
  `estado` (`operativa`, `en_mantenimiento`, `fuera_de_servicio`, `baja`), `costo_adquisicion_centavos`,
  `valor_residual_centavos`, `vida_util_horas` `DECIMAL(14,4)`, `potencia_watts` `DECIMAL(14,4)`,
  `factor_uso_potencia` `DECIMAL(9,6)`, `costo_operativo_centavos_por_hora` `DECIMAL(18,6)` (el
  «mantenimiento por hora» de §5.1, capturado directamente), `horometro_inicial_horas`,
  `horometro_horas`, `fecha_adquisicion`, `garantia_hasta`, `almacen_id`, `ubicacion`, `usuario_id`
  (responsable; se sustituirá o complementará con `empleado_id` cuando exista el módulo de personal).
- El estado solo cambia por `CambiarEstadoMaquina` (motivo obligatorio y auditado; `baja` es final y
  no se permite con mantenimientos abiertos). `Maquina::estaDisponible()` = estado `operativa`.
- `registros_uso_maquina`: `maquina_id`, `inicio`, `fin`, `minutos`, `fuente` (`manual`,
  `orden_produccion`, `api`), `origen_type/origen_id` polimórfico (la OP será un origen; no hay FK a
  `ordenes_produccion`). Horómetro = inicial + Σ minutos/60 de registros no anulados, recalculado
  completo en cada registro. Un uso no se edita ni se borra: se **anula** con motivo.
  Uso con fuente `orden_produccion` exige máquina disponible; ninguna fuente acepta máquinas en `baja`.
- `planes_mantenimiento`: `maquina_id`, `descripcion`, `cada_horas` y/o `cada_dias`,
  `aviso_anticipado_porcentaje`, `horometro_base_horas` y `fecha_base` (se reinician al completar un
  mantenimiento del plan), `activo`.
- `mantenimientos_maquina`: `maquina_id`, `plan_mantenimiento_id` (nullable), `tipo` (`preventivo`,
  `correctivo`), `es_incidencia`, `estado` (`programado`, `en_proceso`, `completado`, `cancelado`),
  `programado_para`, `inicio`, `fin`, `horometro_horas`, `costo_refacciones_centavos`,
  `costo_servicio_centavos` (informativos), `proveedor_servicio`, `refacciones_usadas`,
  `estado_maquina_anterior`, `motivo_cancelacion`. `documento_saldo_id` (gasto real en finanzas) lo
  agregará el bloque de finanzas. Una **incidencia** es un correctivo con `es_incidencia`; puede dejar la
  máquina `fuera_de_servicio`. Iniciar un mantenimiento pasa la máquina a `en_mantenimiento`;
  completarlo o cancelarlo restaura el estado anterior.
- `alertas_mantenimiento`: una alerta **abierta por plan** garantizada por índice único
  (`plan_abierto_id`, que se vacía al cerrar). Se genera cuando
  `horas_desde_base ≥ cada_horas × (1 − aviso%)` o `días_desde_base ≥ cada_dias × (1 − aviso%)`.
  Se evalúa al registrar uso y en el comando diario `krea:revisar-mantenimientos` (06:00 hora comercial).
  Notifica (canal `database`, tipo `mantenimiento_preventivo`) a usuarios activos con
  `maquinaria.mantenimientos.consultar`. Se cierra como `atendida` al completar un mantenimiento del
  plan o `descartada` con motivo.
- Una máquina `en_mantenimiento`/`fuera_de_servicio` no acepta OP nuevas en `en_proceso`. Un
  correctivo abierto durante una OP la pasa a `pausada` (regla para el bloque de OP).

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
  energía_por_hora       = potencia_watts / 1000 × factor_uso_potencia × tarifa_centavos_por_kwh
  mantenimiento_por_hora = costo_operativo_centavos_por_hora (presupuesto anual / horas esperadas, capturado en la máquina)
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
Máquina: costo 1 500 000, residual 150 000, vida 5 000 h → 270.000000 c/h; 120 W (0.12 kW) × 0.8 ×
tarifa 300.000000 c/kWh → 28.800000 c/h; mantenimiento 40 000 / 1 000 h → 40.000000 c/h
(`costo_operativo_centavos_por_hora`);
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
| `versiones_receta`          | `receta_id`, `numero` (único con receta), `estado`, `vigente_desde`, `retirada_en`, `primer_uso_en`, `notas`                                                                                                                                                                                                                         | `receta_id` restrict                                                                                         |
| `componentes_receta`        | `version_receta_id`, `tipo`, `articulo_inventario_id`, `cantidad`, `unidad`, `merma_porcentaje`                                                                                                                                                                                                                                      | versión **cascade solo mientras sea borrador** (la Action impide borrar versiones usadas); artículo restrict |
| `operaciones_receta`        | `version_receta_id`, `secuencia`, `tipo_maquina`, `maquina_id`, `minutos_maquina`, `unidades_por_lote`, `minutos_preparacion`, `minutos_mano_obra`                                                                                                                                                                                   | igual que componentes; `maquina_id` restrict (las máquinas se dan de baja, no se borran)                     |
| `ordenes_produccion`        | `folio` (único), `origen`, `linea_pedido_id`, `numero_division`, `orden_origen_id`, `producto_id`, `version_receta_id`, `cantidad_planeada`, `cantidad_aprobada`, `cantidad_rechazada`, `estado`, `maquina_id`, `prioridad`, `fecha_compromiso`, `iniciada_en`, `terminada_en`, `costo_estimado_*_centavos`, `costo_real_*_centavos` | único (`linea_pedido_id`, `numero_division`); todas restrict                                                 |
| `eventos_orden_produccion`  | `orden_produccion_id`, `estado_anterior`, `estado_nuevo`, `motivo`, `usuario_id`, `ocurrio_en`                                                                                                                                                                                                                                       | restrict; inmutable                                                                                          |
| `consumos_orden_produccion` | `orden_produccion_id`, `componente_receta_id`, `articulo_inventario_id`, `cantidad_estimada`, `cantidad_real`, `costo_unitario_centavos` (18,6), `costo_total_centavos`                                                                                                                                                              | restrict                                                                                                     |
| `reservas_inventario`       | `articulo_inventario_id`, `almacen_id`, `cantidad`, `reservable_type/id` (línea de pedido u OP), `estado` (`activa`, `consumida`, `liberada`), `vence_en`                                                                                                                                                                            | restrict                                                                                                     |
| `movimientos_inventario`    | `articulo_inventario_id`, `almacen_id`, `tipo`, `cantidad` (con signo), `costo_unitario_centavos` (18,6), `costo_total_centavos`, `cpp_resultante` (18,6), `origen_type/id`, `clave_idempotencia` (única), `periodo_financiero_id`, `revierte_a_id`                                                                                  | restrict; inmutable                                                                                          |
| `maquinas`                  | §4                                                                                                                                                                                                                                                                                                                                   | restrict (se dan de baja)                                                                                    |
| `registros_uso_maquina`     | `maquina_id`, `origen_type/id`, `inicio`, `fin`, `minutos`, `fuente`, `anulado_en`                                                                                                                                                                                                                                                   | restrict                                                                                                     |
| `planes_mantenimiento`      | `maquina_id`, `descripcion`, `cada_horas`, `cada_dias`, `aviso_anticipado_porcentaje`, `activo`                                                                                                                                                                                                                                      | restrict                                                                                                     |
| `mantenimientos_maquina`    | §4                                                                                                                                                                                                                                                                                                                                   | restrict; `documento_saldo_id` restrict                                                                      |
| `alertas_mantenimiento`     | `plan_mantenimiento_id`, `maquina_id`, `motivo`, `estado` (`abierta`, `atendida`, `descartada`), `atendida_por`                                                                                                                                                                                                                      | restrict                                                                                                     |
| `tarifas_costeo`            | `clave` (`energia_kwh`, `mano_obra_hora`, `indirectos_porcentaje`, `indirectos_hora`, `comision_pasarela_porcentaje`, `comision_pasarela_fija`…), `valor` (18,6), `vigente_desde`, `vigente_hasta`                                                                                                                                   | sin FK; nunca se editan valores pasados, se crea vigencia nueva                                              |

Permisos de OP implementados en §11.4 (`produccion.ordenes.*`). Los de recetas, costos, tarifas y maquinaria
están en §10.3 (la maquinaria usa el módulo `maquinaria.*`, no `produccion.maquinas.*`). `reservas_inventario`
no existe todavía (pertenece al agente de tienda); ver §11.2.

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

## 10. Implementado en el bloque 4: maquinaria, recetas y costeo estándar

### 10.1 Costeo estándar

- `App\Services\Costeo\CalculadoraCostoEstandar::calcular(VersionReceta $version, string $cantidad = '1',
  ?CarbonInterface $fecha = null): ResultadoCostoEstandar`. BCMath a escala 8; half-up a centavo solo en
  el total de cada componente (materiales, insumos, empaque, máquina, mano de obra, indirectos, otros).
  Reproduce §5.2 (3 616 centavos). `ResultadoCostoEstandar::toArray()` es la instantánea serializable
  que el bloque de OP guardará al planificar; nunca se recalcula con tarifas nuevas.
- Lotes por operación = ⌈cantidad / `unidades_por_lote`⌉. Indirectos: porcentaje y por hora de máquina
  se suman si ambos están configurados. El empaque genérico por unidad (`empaque_unidad`) solo se aplica
  si la versión no tiene componentes de empaque.
- **Nunca se calcula con ceros**: si falta una tarifa requerida, el CPP de un artículo o un dato de la
  máquina, el resultado es `completo = false`, enumera los `faltantes` y los totales son null.
- Capitalizable = materiales + insumos + empaque; no capitalizable = máquina + mano de obra +
  indirectos + otros (§5.3).
- `CalculadoraPrecio`: margen = (precio neto − costo) / precio neto; markup = (precio neto − costo) / costo
  (siempre etiquetados así, nunca «ganancia %»); precio sugerido desde margen o markup redondeado hacia
  arriba al múltiplo comercial (`multiplo_redondeo_precio`). El precio sugerido es solo referencia:
  **nunca** sobrescribe precios de catálogo.
- `tarifas_costeo` (`ClaveTarifaCosteo`): `energia_kwh`, `mano_obra_hora`, `indirectos_porcentaje`,
  `indirectos_hora`, `empaque_unidad`, `merma_porcentaje`, `otros_unidad`, `comision_pasarela_porcentaje`,
  `comision_pasarela_fija`, `multiplo_redondeo_precio`. No se precarga ningún valor. Una vigencia nueva
  cierra `vigente_hasta` de la anterior; no hay edición, borrado ni vigencias retroactivas.

### 10.2 Unidades rechazadas, devoluciones, movimientos y costos de producción (reglas para el bloque de OP)

Armonizadas con `docs/FINANCIAL_RULES.md` §5.2, §8 y la tabla de fórmulas; no las sustituyen:

1. **Unidades rechazadas en una OP terminada**: el costo capitalizable de la entrada se reparte solo entre
   las unidades aprobadas (§6.1); la merma normal prevista en la receta queda dentro de ese costo. El
   material de las unidades rechazadas por encima de la merma normal sale como movimiento `merma`
   (gasto del periodo, categoría `mermas`) en la fecha del rechazo; nunca se capitaliza.
2. **Cancelación en proceso**: los consumos ya emitidos no se borran; lo no recuperable sale como
   `merma`, y lo recuperable reingresa con un movimiento de ajuste/reversa al costo con el que salió.
3. **Devoluciones de clientes** (FINANCIAL_RULES §5.2): reingreso `entrada_devolucion` al costo con el que
   salió la venta (no al costo estándar ni al CPP actual); si no es revendible, esa entrada seguida de
   `merma`. La devolución no reabre la OP ni altera su costo real ni sus varianzas.
4. **Movimientos de producción**: inmutables, con `clave_idempotencia` (§3.2) y en periodo abierto. La
   producción en proceso se valúa con Σ consumos de OP no finales (FINANCIAL_RULES, tabla de inventario).
5. **Costos no capitalizables** (máquina, mano de obra, indirectos, otros) existen solo en el costeo
   gerencial (precio, margen de contribución estándar y varianzas). Electricidad, sueldos y mantenimiento
   reales entran a resultados solo como documentos por pagar, y la depreciación como cálculo gerencial
   (FINANCIAL_RULES §2.2): nunca como movimientos de inventario ni costo de ventas.
6. Los costos de `mantenimientos_maquina` son informativos; el gasto real se liga con `documento_saldo_id`
   cuando exista y solo cuenta una vez en finanzas.

### 10.3 Permisos y pantallas

| Permiso                                                                             | Sensible |
| ----------------------------------------------------------------------------------- | -------- |
| `maquinaria.maquinas.consultar`, `maquinaria.maquinas.administrar`                  | no       |
| `maquinaria.mantenimientos.consultar`, `maquinaria.mantenimientos.registrar`        | no       |
| `maquinaria.documentos.gestionar` (las facturas solo se descargan con este permiso) | no       |
| `produccion.recetas.consultar`, `produccion.recetas.editar`                         | no       |
| `produccion.recetas.activar`                                                        | sí       |
| `produccion.costos.consultar` (las pantallas de receta nunca exponen costos sin él) | sí       |
| `produccion.tarifas.editar`                                                         | sí       |

Pantallas: `/admin/maquinaria/{maquinas, tipos, mantenimientos (lista + calendario mensual), alertas}` y
`/admin/produccion/{recetas, versiones/{id} (editor), tarifas, costeo}`. Documentos de máquina en disco
privado `local`, descarga autorizada por `DocumentoMaquinaPolicy` y auditada.

### 10.4 Pruebas

§9 pruebas 3 (parte de recetas), 9, 11 (horómetro y alertas) y 13 cubiertas en
`tests/Feature/Produccion` y `tests/Feature/Maquinaria`; la prueba 10 queda cubierta en lo que toca al
costeo (la instantánea no cambia con tarifas nuevas). La parte de OP está en §11.6.

## 11. Implementado en la ola 2: órdenes de producción

### 11.1 Esquema

| Tabla (migración `2026_12_22_*`) | Notas                                                                                                                                                                                                                                                |
| -------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `ordenes_produccion`             | Lo de §8 más `variante_producto_id`, `receta_id`, `almacen_id`, `cantidad_producida`, `motivo_*`, `instantanea_costo_estandar` (JSON), `costo_merma_centavos`, `planificada_en`, `liberada_en`, `finalizada_en` (corte de la producción en proceso). |
| `eventos_orden_produccion`       | Bitácora inmutable de transiciones.                                                                                                                                                                                                                  |
| `consumos_orden_produccion`      | Una fila por componente (único `orden`, `componente`); `costo_estimado_unitario_centavos` (CPP de la instantánea), `cantidad_recuperada` (cancelación).                                                                                              |
| `tiempos_orden_produccion`       | Tiempos de `maquina` (ligados a `registros_uso_maquina`) y `mano_obra` (ligados a `actividades_empleado` con `asignable` = OP). Se anulan, no se editan.                                                                                             |

Cambios en tablas propias de maquinaria: `maquinas.empleado_id` (operador responsable, catálogo de personal) y
`mantenimientos_maquina.documento_saldo_id` (cuenta por pagar del servicio). Serie de folios `orden_produccion`
(`OP-`) en `ProduccionSeeder`.

### 11.2 Ciclo y decisiones

- Estados exactamente los de §1.2 (`en_cola` se muestra como «Liberada (en cola)»). Transiciones en
  `EstadoOrdenProduccion`; cada cambio escribe un evento y se audita.
- **Origen**: `linea_pedido` (idempotente por `linea_pedido_id` + `numero_division`; la división 1 se devuelve si ya
  existe, también en carreras por la llave única), `stock` y `retrabajo`. El origen `muestra` queda pendiente.
- **Planificar** congela la versión activa (`marcarUsada`) y la instantánea de `CalculadoraCostoEstandar` para la
  cantidad; los consumos estimados se redondean half-up a 4 decimales.
- **Liberar** exige máquina asignada si la receta tiene tiempo de máquina y aparta el material (§3.1): dos OP no
  pueden liberarse con el mismo material, ni una OP con lo reservado por un pedido.
- **Iniciar** exige que la máquina de la OP y las de las operaciones congeladas estén `operativa` (con bloqueo).
  Un mantenimiento iniciado o una incidencia que detiene la máquina **pausa** las OP en proceso de esa máquina
  (`PausarOrdenesPorMaquina`); no se puede reanudar mientras la máquina no esté disponible.
- **Movimientos** (no existen `ajuste_consumo_produccion` ni `entrada_producto_terminado` en
  `TipoMovimientoInventario`; no se agregaron porque el servicio de inventario es de otro agente):
  consumo `consumo_produccion` `op:{id}:consumo:{componente}`; ajuste de más `consumo_produccion`
  `op:{id}:ajuste:{componente}[:n]`; devolución de sobrante `entrada_produccion` al costo con el que salió;
  producto terminado `entrada_produccion` `op:{id}:entrada`; mermas `merma` `op:{id}:merma:{n}`.
- **Capitalización**: solo materiales, insumos y empaque. La entrada se registra por las piezas **producidas** al
  costo C / producidas y las rechazadas salen enseguida como `merma` del producto terminado (equivale a §6.1:
  las aprobadas quedan al costo capitalizable / producidas y el exceso es gasto del periodo).
- **Cancelación en proceso** (`produccion.ordenes.cancelar_en_proceso`): reintegra todo lo consumido por
  componente (`op:{id}:reintegro:{componente}`, al costo de salida) y da de baja como `merma` lo no recuperable.
  Así el inventario no recalcula el CPP con costos ajenos y GO = −ΔInv. Si el CPP del almacén cambió entre el
  consumo y la cancelación, la merma usa el CPP vigente (diferencia de centavos posible, la identidad se
  mantiene).
- **Pedido**: `GestionarPedidos::cambiarFabricacion` pasa a `en_proceso` al iniciar la primera OP y a `terminada`
  cuando todas las líneas fabricables tienen aprobado ≥ cantidad. `GestionarPedidos::cancelar` no cancela las OP;
  `CancelarPedidoConProduccion` cancela primero las OP activas (falla si alguna está en control de calidad).
- **Costo real y varianzas** (`CostoRealOrdenProduccion`): material = Σ costo de consumos; máquina y mano de obra =
  minutos reales × tarifas de la **instantánea**, por lo que sus varianzas son puramente de eficiencia;
  indirectos según la instantánea. Varianzas de cantidad y precio de material, tiempo de máquina, mano de obra,
  rendimiento (rechazos) y total, en BCMath (escala 8, redondeo half-up al final); sin tarifa → `null`.
- **Depreciación** (`IndicadoresFinancieros::depreciacion`): por máquina, horas de `registros_uso_maquina` no
  anulados contadas por `inicio`; acumulado = min(costo − residual, round(horas × (costo − residual) / vida
  útil)) y la del rango es la diferencia de acumulados (nunca supera el monto depreciable). Máquinas sin costo o
  vida útil no deprecian. No crea documentos ni movimientos financieros.
- **Producción en proceso** (`IndicadoresFinancieros::produccionEnProceso`): −Σ movimientos con origen OP de
  órdenes no finalizadas al corte (`finalizada_en`); `inventario()` la incluye.
- **Mantenimiento**: completar con costo de servicio puede generar la cuenta por pagar (`RegistrarGasto`,
  idempotente `mantenimiento_maquina:{id}`, categoría elegida, por omisión `gastos_operativos`); requiere
  `finanzas.gastos.registrar`. Las refacciones siguen siendo informativas.
- **Recepción de compra**: `RegistrarRecepcionCompra` crea su documento por pagar con `RegistrarDocumentoCompra`
  en la misma transacción.

### 11.3 Pantallas

`/admin/produccion/tablero` (cola por estado, máquinas ocupadas y fuera de operación), `/admin/produccion/ordenes`
(lista, alta para stock, detalle con consumos, tiempos, historial y, con `produccion.costos.consultar`, costos y
varianzas), `/admin/produccion/ordenes/{id}/hoja-trabajo` (imprimible, sin costos) y `/admin/produccion/taller`
(tableta: iniciar, pausar, reanudar y registrar minutos). Crear la OP de una línea:
`POST /admin/produccion/lineas-pedido/{linea}/orden`.

### 11.4 Permisos

| Permiso                                  | Descripción                                                             | Sensible |
| ---------------------------------------- | ----------------------------------------------------------------------- | -------- |
| `produccion.ordenes.consultar`           | Tablero, órdenes y hoja de trabajo (sin costos)                         | no       |
| `produccion.ordenes.planificar`          | Crear, planificar (congela receta y costo), asignar máquina, liberar    | no       |
| `produccion.ordenes.dividir`             | Dividir órdenes y crear divisiones nuevas de una línea                  | no       |
| `produccion.ordenes.ejecutar`            | Iniciar, pausar, reanudar, tiempos, consumo real, calidad y terminación | no       |
| `produccion.ordenes.cancelar`            | Cancelar órdenes que aún no inician                                     | no       |
| `produccion.ordenes.cancelar_en_proceso` | Cancelar órdenes en proceso (el material consumido pasa a merma)        | sí       |

El rol sugerido `produccion` recibe todos menos `cancelar_en_proceso`.

### 11.5 Pendiente

Origen `muestra`; reservas de componentes al confirmar el pedido (§3.1); botón «Crear orden» en el detalle
del pedido (pantalla del agente comercial; la ruta ya existe); tipos de movimiento específicos si el dueño de
`ServicioInventario` los agrega.

### 11.6 Pruebas

`tests/Feature/Produccion/OrdenesProduccionTest.php` (ciclo completo desde pedido hasta entrega, idempotencia de
creación y consumos, competencia por el último material, máquina en mantenimiento, versión congelada, varianzas
exactas, cancelación en proceso, depreciación), `OrdenesProduccionHttpTest.php` (autorización y costos ocultos),
`tests/Feature/Maquinaria/MantenimientoCuentaPorPagarTest.php`, `tests/Feature/Compras/RecepcionCompraTest.php`
(CxP desde recepción), los escenarios de `docs/FINANCIAL_SCENARIOS.md` §7 y
`tests/Concurrencia/ProduccionConcurrenteTest.php` (dos procesos reales en MySQL).

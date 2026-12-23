# Reglas financieras de KREA LAB

Documento **vinculante** para las fases de ventas, finanzas, compras e inventario. Se escribió antes
de implementar (2026-12-02): si el código contradice este documento, el código está mal o el
documento debe actualizarse primero con una decisión explícita.

Convenciones heredadas de `docs/ARCHITECTURE.md`:

- Importes: `BIGINT` en **centavos MXN**, sufijo `_centavos`, nunca `float`.
- Tarifas unitarias: `DECIMAL(18,6)` con `BCMath\Number`. Cantidades físicas: `DECIMAL(14,4)`.
- Almacenamiento en UTC; el **día comercial** y los periodos se delimitan en `America/Mexico_City`
  (`config('krea.zona_horaria_comercial')`).
- Comisiones de Openpay: según `docs/OPENPAY.md` §7, no se programan tarifas; se registran al conciliar.

> Este documento define reglas **gerenciales** internas. No determina obligaciones fiscales.
> Tasas de impuestos, tratamiento de IVA y facturación deben validarse con el contador del negocio.

Los escenarios verificables (registros por tabla, efecto en indicadores, invariantes y nombre de la
prueba Pest) de cada regla están en `docs/FINANCIAL_SCENARIOS.md`, que forma parte de este diseño.

---

## 1. Fuentes únicas de verdad

Cada hecho económico vive en **un solo registro**. Los reportes se derivan; nunca se capturan dos veces.

| Hecho                               | Fuente única                                                                  | Fecha que lo ubica en el tiempo |
| ----------------------------------- | ----------------------------------------------------------------------------- | ------------------------------- |
| Compromiso comercial con el cliente | `pedidos` + `lineas_pedido`                                                   | `confirmado_en`                 |
| **Venta reconocida (ingreso)**      | `ventas` + `lineas_venta` (se crea al entregar, §3)                           | `reconocida_en`                 |
| Saldo que el cliente debe (CxC)     | `documentos_saldo` con `naturaleza = por_cobrar`                              | `fecha_documento`               |
| **Cobro / pago de dinero**          | `pagos` (`direccion` = `entrada` / `salida`)                                  | `fecha_pago`                    |
| Liquidación de un saldo             | `aplicaciones_pago`                                                           | `aplicado_en`                   |
| Gasto o compra devengada (CxP)      | `documentos_saldo` con `naturaleza = por_pagar`                               | `fecha_documento`               |
| Saldo de cada cuenta de dinero      | `movimientos_financieros`                                                     | `fecha_movimiento`              |
| Costo de lo vendido                 | movimientos de inventario de salida por venta (ver `docs/PRODUCTION.md` §3.2) | fecha del movimiento            |

Regla de oro: **el estado de resultados lee `ventas`, `notas_credito`, `documentos_saldo` por pagar y
costo de inventario; el flujo de efectivo lee `movimientos_financieros`.** Ningún reporte suma
`pagos` como ingreso ni `ventas` como dinero recibido.

## 2. Evitar doble conteo

### 2.1 Ingresos

- Una venta produce **un** ingreso (`ventas`). Su cobro produce **un** `pago` de entrada, que genera
  **un** `movimiento_financiero` y se **aplica** al documento por cobrar. El pago no es ingreso.
- Un cobro de contado (mostrador) crea en la misma transacción de BD: venta → documento por cobrar
  → pago → aplicación. Ingreso = 1 vez; entrada de efectivo = 1 vez.
- Un pedido cobrado y no entregado es **anticipo** (pasivo), no ingreso (§4).

### 2.2 Gastos y compras

- Una compra o gasto crea un `documento_saldo` **por pagar** (devengado). El pago posterior crea un
  `pago` de salida que lo **liquida** mediante `aplicaciones_pago`. El pago no es gasto.
- Gasto de contado: documento por pagar + pago + aplicación en la misma transacción.
- **Compras de inventario** (filamento, resina, MDF, acrílico, empaques) **no son gasto**: son activo
  (inventario). Se vuelven costo de ventas cuando se consumen o venden, valuadas a costo promedio
  ponderado (`docs/PRODUCTION.md` §7). El documento por pagar existe igual, con
  `categoria_financiera` de tipo `inventario`.
- **Orden de compra ≠ compra devengada.** La orden de compra (`compras` en estado `borrador`/`enviada`)
  es solo un compromiso: no crea documento de saldo, pago ni movimiento de inventario. Al **recibir**
  el material se crean, en la misma transacción, el `movimiento_inventario` tipo `entrada_compra`
  (costo = base sin impuestos acreditables) y el documento por pagar por lo **recibido**
  (recepción parcial = documento parcial). Así la CxP y el inventario nacen juntos y una sola vez.
- Activos fijos (máquinas): documento por pagar con categoría tipo `activo_fijo`; no son gasto del
  periodo. Su **depreciación gerencial** (no fiscal) se calcula por horas de uso con la misma tarifa
  de `docs/PRODUCTION.md` §5.1: Σ minutos de `registros_uso_maquina` del periodo / 60 ×
  `(costo_adquisicion − valor_residual) / vida_util_horas`, redondeada half-up a centavo por máquina y
  periodo. No crea documento de saldo, pago ni movimiento financiero (no es salida de dinero); se
  reporta como renglón propio dentro de gastos operativos (§9). La depreciación fiscal es distinta y la
  define el contador.

### 2.3 Movimientos que no son ingreso ni gasto

| Operación                                                           | Registro                                                                          | Efecto en resultados                   |
| ------------------------------------------------------------------- | --------------------------------------------------------------------------------- | -------------------------------------- |
| Transferencia entre cuentas propias (banco → caja, Openpay → banco) | `transferencias_internas` con **dos** movimientos (salida y entrada) ligados      | Ninguno. Neto en flujo consolidado = 0 |
| Préstamo recibido (capital)                                         | Pago de entrada tipo `financiamiento` + documento por pagar naturaleza `prestamo` | Ninguno                                |
| Abono a capital del préstamo                                        | Pago de salida aplicado al documento del préstamo                                 | Ninguno                                |
| **Intereses y comisiones del préstamo**                             | Documento por pagar categoría `gasto_financiero`                                  | Gasto financiero                       |
| Aportación de capital del dueño/socios                              | Pago de entrada tipo `aportacion_capital`                                         | Ninguno                                |
| Retiro del dueño                                                    | Pago de salida tipo `retiro_capital`                                              | Ninguno                                |
| IVA cobrado / IVA pagado                                            | Columnas de impuesto en ventas y documentos                                       | Ninguno (se reporta aparte)            |

Préstamo recibido: el documento tiene `naturaleza = prestamo` (no `por_pagar`), `origen` = el pago de
entrada, `total_centavos = saldo_centavos` = principal. Los pagos de tipo `financiamiento`,
`aportacion_capital` y `retiro_capital` se registran con `saldo_no_aplicado_centavos = 0` (no son
anticipos); solo `cobro_cliente` y `pago_proveedor` pueden quedar con saldo no aplicado. Abonos a
capital e intereses se pagan con `tipo = financiamiento`.

Cada `pago` exige un `tipo` (`cobro_cliente`, `pago_proveedor`, `financiamiento`,
`aportacion_capital`, `retiro_capital`, `reembolso_cliente`, `otro`) y cada `categoria_financiera` un
`tipo_resultado` (`ingreso`, `costo`, `gasto_operativo`, `gasto_financiero`, `inventario`,
`activo_fijo`, `pasivo`, `capital`, `neutro`). Solo `ingreso`, `costo`, `gasto_operativo` y
`gasto_financiero` entran al estado de resultados.

## 3. Criterio de reconocimiento del ingreso

**Decisión: el ingreso se reconoce en la entrega (cumplimiento), no en el cobro.**

- Momento: el pedido o la línea pasa a `entregado` (mostrador, envío confirmado como entregado o
  recolección). En ese instante se crea la `venta` con `reconocida_en` y las líneas entregadas.
- Entrega parcial: se reconoce solo lo entregado; el resto del cobro sigue como anticipo.
- Servicios (grabado sobre pieza del cliente): se reconocen al entregar la pieza.

Justificación:

1. KREA LAB fabrica sobre pedido con anticipos; cobrar no significa haber cumplido. Reconocer en el
   cobro inflaría ventas de pedidos que pueden cancelarse y reembolsarse.
2. El costo de ventas (consumo de material) ocurre en producción/entrega; reconocer el ingreso al
   entregar empareja ingreso y costo en el mismo periodo y el margen es real.
3. Los pagos en tienda/SPEI llegan días después (`docs/OPENPAY.md` §4); el ingreso no debe depender
   de la latencia de la pasarela.

El criterio queda fijo. Hacerlo configurable solo sería seguro con un cambio de política al inicio de
un periodo y sin periodos abiertos con ventas; no se implementa en la primera versión.

## 4. Anticipos

- Un pago recibido antes de la venta se registra como `pago` con `pedido_id` y queda con
  `saldo_no_aplicado_centavos > 0`. Se reporta como **anticipos de clientes (pasivo)**.
- Al reconocer la venta se crea el documento por cobrar y el sistema aplica automáticamente los
  anticipos del pedido (`aplicaciones_pago`) en orden de `fecha_pago`.
- Mientras el pedido no se entregue, el anticipo **no** se aplica a ningún documento: la primera
  aplicación ocurre al reconocer la venta.
- Cancelación con anticipo: o se reembolsa (§5.3) o queda como saldo a favor del cliente; nunca se
  convierte en ingreso sin una venta (una penalización por cancelación se registra como venta de un
  concepto `cargo_cancelacion`, explícita y autorizada).

## 5. Descuentos, devoluciones y reembolsos

### 5.1 Descuentos

- Descuento por línea: `descuento_centavos` en `lineas_pedido` / `lineas_venta`.
- Descuento global del pedido: se **prorratea** a las líneas proporcional a su importe, con método
  de residuo mayor para que Σ prorrateos = descuento global exacto. Así IVA y margen por línea son
  correctos.
- Cupones y promociones se guardan con su origen (`promocion_id`) para análisis, pero el importe vive
  solo en la línea.

### 5.2 Devoluciones y bonificaciones (venta ya reconocida)

- Se registran en `notas_credito` + `lineas_nota_credito` (interna, no fiscal), ligadas a la `venta`.
- Reducen **ventas netas** en la fecha de la nota de crédito (no se edita la venta original).
- Devolución con mercancía: si es revendible, entrada a inventario (`entrada_devolucion`) al costo con
  el que salió; si no, esa entrada seguida de un movimiento de merma (gasto del periodo).
- La nota de crédito genera un documento `por_cobrar` de **importes negativos** (`origen` = nota de
  crédito, `total_centavos < 0`, `saldo_centavos` entre `total_centavos` y 0). La CxC suma saldos con
  signo, por lo que el saldo pendiente del cliente baja de inmediato. Si hay dinero de por medio, el
  `pago` de salida del reembolso se **aplica** a ese documento negativo hasta dejarlo en 0.

### 5.3 Reembolsos (total o parcial)

- `reembolsos` siempre referencia un `pago` de entrada y genera un `pago` de salida tipo
  `reembolso_cliente` (con su movimiento financiero). Σ reembolsos de un pago ≤ monto del pago.
- Efecto según el momento:
    - Antes de reconocer la venta → reduce `saldo_no_aplicado_centavos` del pago origen (anticipos,
      pasivo); no puede exceder ese saldo. **Sin efecto en resultados.**
    - Después → requiere nota de crédito previa por el mismo importe; reduce ventas netas.
- Openpay: solo tarjeta y, hasta verificar en sandbox, un reembolso por cargo (`docs/OPENPAY.md`
  §6.1). Tienda/SPEI se reembolsan por transferencia fuera de la pasarela, registrada igual.
- Reembolso por pasarela en dos fases: `RegistrarReembolso::reservar()` valida todo localmente (mismas reglas,
  nota de crédito incluida) con pedido y cobro bloqueados y deja el reembolso `solicitado` **sin** pago de salida;
  después se llama a Openpay, se anota su id y `completar()` crea el pago de salida (`procesado`). Rechazo
  definitivo → `fallido`; confirmado por la pasarela pero no registrable → queda `solicitado` con el id, auditoría
  `reembolso_pendiente_registro` y se completa desde el ERP o con el webhook `charge.refunded`, sin reembolsar dos veces.
- La nota de crédito de un reembolso debe ser del mismo cliente y de la misma venta que el cobro.
- Reembolso en efectivo de una caja: exige su sesión abierta, valida el efectivo disponible y queda en la sesión.
- Contracargo aceptado = reembolso forzado con `motivo = contracargo`; su comisión es gasto.

## 6. Comisiones de Openpay y envío

- La cuenta Openpay es una `cuenta_financiera` de tipo `pasarela`. El cobro entra por el monto bruto.
- La comisión (e IVA de la comisión) se registra **al conciliar** contra el reporte de Openpay como
  documento por pagar categoría `comisiones_pasarela` (gasto operativo) liquidado contra la cuenta
  Openpay. El retiro (`payout`) a banco es una **transferencia interna**.
- Envío **cobrado** al cliente: línea de venta de concepto `envio` → ingreso (se reporta separado en
  "ingresos por envío"). Envío **absorbido**: sin línea de ingreso; la guía pagada a la paquetería es
  gasto categoría `envios`. Nunca se registra un ingreso negativo para "absorber" envío.

## 7. Impuestos y redondeo

- Tasas de impuesto: **configurables** en `tasas_impuesto` (nombre, tasa `DECIMAL(18,6)`, vigencia).
  No se fija en código ninguna tasa ni obligación; la tasa vigente y si un concepto está exento o
  gravado la define el negocio con su contador.
- Precios: cada producto guarda `precio_centavos` y el indicador `precio_incluye_impuestos`
  (configurable globalmente). El sistema siempre almacena por línea `subtotal_centavos` (base),
  `impuesto_centavos` y `total_centavos`.
- **Redondeo: half-up (medio hacia arriba, alejándose de cero) a centavo, por línea.**
    - Base sin impuesto conocida: `impuesto = round_half_up(base × tasa)`.
    - Precio con impuesto incluido: `base = round_half_up(total / (1 + tasa))`, `impuesto = total − base`
      (el total que vio el cliente se respeta al centavo).
    - Total del documento = Σ líneas. **Nunca** se recalcula el impuesto sobre el total.
    - Justificación: el desglose por concepto es el que usan los comprobantes por partida, evita
      diferencias entre lo que ve el cliente y lo que se guarda, y es reproducible. Half-up es la regla
      comercial esperada por usuarios; banker's rounding generaría diferencias "raras" al centavo.
- Operaciones intermedias con `BCMath\Number` a escala ≥ 6; se redondea **una sola vez** al producir
  el importe en centavos de la línea.
- Ventas y utilidad se reportan **sin impuestos**; cobros y flujo **con** impuestos (es dinero real).

## 8. Margen y markup

```
utilidad_bruta_centavos = precio_neto_centavos − costo_centavos
margen  = utilidad_bruta / precio_neto     (sobre venta)
markup  = utilidad_bruta / costo           (sobre costo)
precio desde margen objetivo  = costo / (1 − margen)
precio desde markup objetivo  = costo × (1 + markup)
margen = markup / (1 + markup)        markup = margen / (1 − margen)
```

Ejemplo (valores ilustrativos): costo 6 000 centavos ($60.00), precio neto sin IVA 10 000 ($100.00).

- Utilidad bruta = 4 000 centavos. Margen = 4 000 / 10 000 = **40.00 %**. Markup = 4 000 / 6 000 = **66.67 %**.
- Margen objetivo 40 % → precio = 6 000 / 0.60 = 10 000 centavos.
- Markup objetivo 40 % → precio = 6 000 × 1.40 = 8 400 centavos → margen real 28.57 %.
- Con descuento de 1 000 centavos: precio neto 9 000, margen = 3 000 / 9 000 = 33.33 %.

Los porcentajes se calculan con BCMath a escala 6 y se presentan con 2 decimales. Precios sugeridos
se redondean half-up a centavo (o al múltiplo comercial configurado, p. ej. 100 centavos, siempre hacia
arriba para no perder margen). La UI etiqueta siempre "margen" o "markup", nunca "ganancia %".

## 9. Glosario de indicadores (fórmulas compartidas)

Todas se calculan en **un solo servicio**: `App\Services\Finanzas\IndicadoresFinancieros`. Dashboard,
reportes, exportaciones y API lo consumen; ningún controlador ni componente Vue recalcula. Cada
indicador recibe un rango de fechas comerciales (convertido a UTC) y devuelve centavos.

| Indicador                       | Fórmula                                                                                                                                                                                                     | Fuente / fecha                                     |
| ------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------- |
| Ventas brutas                   | Σ `lineas_venta.cantidad × precio_unitario_centavos` (base, sin impuestos, antes de descuentos)                                                                                                             | `ventas.reconocida_en`                             |
| Descuentos                      | Σ `lineas_venta.descuento_centavos`                                                                                                                                                                         | `ventas.reconocida_en`                             |
| Devoluciones y bonificaciones   | Σ `lineas_nota_credito.subtotal_centavos`                                                                                                                                                                   | `notas_credito.fecha`                              |
| **Ventas netas**                | Ventas brutas − Descuentos − Devoluciones y bonificaciones                                                                                                                                                  | —                                                  |
| Costo de ventas                 | Σ costo de salidas de inventario por venta − costo de devoluciones reingresadas                                                                                                                             | fecha del movimiento                               |
| **Utilidad bruta**              | Ventas netas − Costo de ventas                                                                                                                                                                              | —                                                  |
| Gastos operativos               | Σ documentos por pagar con `tipo_resultado ∈ {gasto_operativo}` (base sin impuestos acreditables) + costo de movimientos de inventario `merma` y de consumo de OP `muestra` + depreciación gerencial (§2.2) | `fecha_documento` / fecha del movimiento / periodo |
| **Utilidad operativa estimada** | Utilidad bruta − Gastos operativos                                                                                                                                                                          | —                                                  |
| Resultado financiero            | − gastos financieros (intereses, comisiones de préstamos)                                                                                                                                                   | `fecha_documento`                                  |
| **Cobros**                      | Σ `pagos.monto_centavos` con `direccion = entrada` y `tipo = cobro_cliente` − reembolsos a clientes                                                                                                         | `pagos.fecha_pago`                                 |
| **Flujo de efectivo neto**      | Σ entradas − Σ salidas de `movimientos_financieros`, **excluyendo** transferencias internas en vista consolidada                                                                                            | `fecha_movimiento`                                 |
| **CxC**                         | Σ `documentos_saldo.saldo_centavos` con `naturaleza = por_cobrar`, estado ≠ cancelado, al corte                                                                                                             | corte                                              |
| Anticipos y saldos a favor      | Σ `pagos.saldo_no_aplicado_centavos` de pagos `tipo = cobro_cliente`                                                                                                                                        | corte                                              |
| **CxP**                         | Σ `documentos_saldo.saldo_centavos` con `naturaleza = por_pagar`                                                                                                                                            | corte                                              |
| Préstamos por pagar             | Σ `documentos_saldo.saldo_centavos` con `naturaleza = prestamo` (se reporta separado de la CxP)                                                                                                             | corte                                              |
| Inventario (valor)              | Σ `movimientos_inventario.costo_total_centavos` con signo (entradas +, salidas −) + producción en proceso (Σ `consumos_orden_produccion.costo_total_centavos` de OP no finales)                             | corte                                              |
| Margen bruto %                  | Utilidad bruta / Ventas netas                                                                                                                                                                               | —                                                  |

Conciliación entre resultados y flujo (explica por qué no coinciden):

```
flujo_operacion = utilidad_operativa_estimada
                + depreciación gerencial              (no es salida de dinero)
                − Δ CxC + Δ anticipos y saldos a favor
                + Δ CxP operativa                     (por_pagar sin categorías activo_fijo ni gasto_financiero)
                − Δ inventario                        (compras − costo de ventas − mermas ± ajustes)
                + impuestos trasladados devengados − impuestos acreditables devengados
                                                      (solo de documentos de operación)
                − impuestos enterados
flujo_inversion      = − pagos aplicados a documentos con categoría activo_fijo
flujo_financiamiento = préstamos recibidos − abonos a capital − intereses pagados
                     + aportaciones − retiros
flujo_neto = flujo_operacion + flujo_inversion + flujo_financiamiento
```

Los impuestos aparecen porque CxC y CxP se registran con impuestos y los resultados sin ellos. La
igualdad es exacta (no aproximada) cuando todos los hechos del periodo pasan por este modelo; los
casos numéricos están en `docs/FINANCIAL_SCENARIOS.md`.

El reporte de flujo se presenta por categorías (operación, inversión, financiamiento) a partir de
`categorias_financieras.seccion_flujo`. La categoría de un `movimiento_financiero` es la del documento
al que se aplica su pago; un cobro sin aplicar usa la categoría de anticipos (operación); pagos de
financiamiento y capital usan la suya. **Un pago no puede aplicarse a documentos de distinta
`seccion_flujo`.** Intereses pagados se presentan en financiamiento (política gerencial fija).

## 10. Periodos financieros

- Periodo = mes calendario en zona comercial. Estados: `abierto` → `cerrado` → `reabierto` → `cerrado`.
- Todo documento tiene `fecha_contable`; el periodo se resuelve por esa fecha. **No se puede crear,
  cancelar ni revertir con fecha dentro de un periodo cerrado.** La validación vive en una sola
  Action (`AsegurarPeriodoAbierto`) llamada por todas las operaciones financieras y de inventario.
- Cerrar: permiso `finanzas.periodos.cerrar`; verifica que no haya pagos sin aplicar marcados como
  "por conciliar", guarda una instantánea de indicadores (`periodos_financieros.resumen` JSON).
- Reabrir: permiso sensible `finanzas.periodos.reabrir` + 2FA del ERP + `motivo` obligatorio;
  registro en `registros_auditoria`. Al volver a cerrar se guarda nueva instantánea y la anterior se
  conserva en el historial.
- Correcciones de periodos cerrados: **asiento de reversa en el periodo abierto actual**, con
  referencia al documento original (`revierte_a_id`), no edición retroactiva.

## 11. Inmutabilidad

- Ningún registro financiero se borra: ventas, notas de crédito, documentos de saldo, pagos,
  aplicaciones, reembolsos, movimientos, transferencias. FK con `restrictOnDelete()` y sin
  `SoftDeletes` (borrado lógico ocultaría hechos). Los modelos lanzan excepción en `deleting`.
- Una vez `registrado`, un documento solo cambia de estado. Importes, fechas y cuentas no se editan.
- Corregir = **cancelar con reversa**: se crea un registro espejo con signo contrario
  (`revierte_a_id`), y el original pasa a `cancelado` con `cancelado_por`, `cancelado_en` y `motivo`.
- Borradores (`borrador`) sí se editan y se pueden descartar; no afectan indicadores.
- Toda creación, cancelación y reapertura se audita con `RegistradorAuditoria` e id de correlación.
- Idempotencia: `pagos.clave_idempotencia` única (p. ej. `openpay:{intento_pago.uuid}`) para que un
  webhook duplicado nunca cree dos cobros.

## 12. Comprobantes y CFDI

- El sistema emite **comprobantes internos** (nota de venta, recibo de pago, nota de crédito). Todos
  llevan la leyenda visible: **"Este documento no es un comprobante fiscal digital (CFDI)."**
- No se genera, timbra ni simula ningún CFDI. Cuando el negocio contrate un PAC autorizado se
  implementará la interfaz `App\Services\Facturacion\ProveedorCfdi` y la tabla `facturas_fiscales`
  (`venta_id`, `uuid_fiscal`, `serie`, `folio`, `estado`, `xml_ruta`, `pdf_ruta`, `cancelada_en`).
- Preparación (campos opcionales, sin validación fiscal hasta entonces): en clientes `rfc`,
  `razon_social`, `regimen_fiscal`, `codigo_postal_fiscal`, `uso_cfdi`; en productos `clave_producto_sat`,
  `clave_unidad_sat`, `objeto_impuesto`. Catálogos y reglas fiscales los valida el contador/PAC.

## 13. Tablas propuestas del módulo de finanzas

Decisión: **un solo diseño documento-saldo** (`documentos_saldo` con `naturaleza`) en lugar de tablas
separadas de CxC y CxP. Motivo: pagos, aplicaciones, antigüedad de saldos, cancelación y periodos son
idénticos en ambos sentidos; una tabla evita lógica duplicada. Los reportes filtran por `naturaleza`.

Todas: `id`, `created_at`, `updated_at`; importes `BIGINT` `_centavos`; usuario creador
`creado_por` FK `users` `restrictOnDelete` (los usuarios se desactivan, no se borran).

**`cuentas_financieras`** — `nombre`, `tipo` (`caja`, `banco`, `pasarela`, `tarjeta_credito`),
`moneda` (`MXN`), `banco`, `ultimos_digitos`, `saldo_inicial_centavos`, `fecha_saldo_inicial`,
`activa`. Saldo = inicial + Σ movimientos (nunca columna editable; se puede cachear y reconciliar).

**`categorias_financieras`** — `nombre`, `clave` (única), `tipo_resultado` (§2.3),
`seccion_flujo` (`operacion`, `inversion`, `financiamiento`, `ninguna`), `padre_id` (FK self,
`restrictOnDelete`), `activa`, `es_sistema` (las de sistema no se desactivan).

**`periodos_financieros`** — `anio`, `mes` (único compuesto), `inicia_en`, `termina_en` (UTC
calculado desde zona comercial), `estado`, `cerrado_por`, `cerrado_en`, `resumen` JSON.
Historial de cierres/reaperturas en `eventos_periodo_financiero` (`periodo_financiero_id`
`restrictOnDelete`, `accion`, `motivo`, `usuario_id`, `ocurrio_en`).

**`documentos_saldo`** — `naturaleza` (`por_cobrar`, `por_pagar`, `prestamo`), `origen_type`/`origen_id`
(venta, compra, gasto, nota de crédito, préstamo), `contraparte_type`/`contraparte_id` (cliente o
proveedor), `categoria_financiera_id` (FK `restrictOnDelete`), `periodo_financiero_id` (FK
`restrictOnDelete`), `folio`, `fecha_documento`, `fecha_vencimiento`, `subtotal_centavos`,
`impuesto_centavos`, `total_centavos`, `saldo_centavos`, `estado` (`borrador`, `pendiente`,
`parcial`, `liquidado`, `cancelado`), `revierte_a_id` (FK self `restrictOnDelete`), `motivo_cancelacion`.
Índice `(naturaleza, estado, fecha_vencimiento)`. `CHECK saldo_centavos BETWEEN 0 AND total_centavos`
para documentos positivos y `BETWEEN total_centavos AND 0` para negativos (notas de crédito, §5.2).

**`pagos`** — `uuid` (único), `direccion` (`entrada`, `salida`), `tipo` (§2.3),
`cuenta_financiera_id` (FK `restrictOnDelete`), `metodo` (`efectivo`, `transferencia`, `tarjeta`,
`tienda`, `spei`, `otro`), `monto_centavos` (> 0), `saldo_no_aplicado_centavos`, `fecha_pago`,
`pedido_id` (nullable, FK `restrictOnDelete`), `contraparte_type`/`contraparte_id`,
`intento_pago_id` (nullable, FK a `intentos_pago` de `docs/OPENPAY.md`, `restrictOnDelete`, único),
`referencia`, `clave_idempotencia` (única), `periodo_financiero_id`, `estado` (`registrado`,
`cancelado`), `revierte_a_id`.

**`aplicaciones_pago`** — `pago_id` (FK `restrictOnDelete`), `documento_saldo_id` (FK
`restrictOnDelete`), `monto_centavos` (> 0), `aplicado_en`, `estado`, `revierte_a_id`. Regla:
Σ aplicaciones activas de un pago ≤ `pagos.monto_centavos`; Σ sobre un documento ≤ `|total_centavos|`
(sobre un documento negativo solo se aplican pagos de salida tipo `reembolso_cliente`).
Ambos saldos se actualizan con `lockForUpdate` en la misma transacción.

**`movimientos_financieros`** — `cuenta_financiera_id` (FK `restrictOnDelete`), `tipo` (`entrada`,
`salida`), `monto_centavos` (> 0), `fecha_movimiento`, `origen_type`/`origen_id` (pago o
transferencia interna; único compuesto), `categoria_financiera_id`, `periodo_financiero_id`,
`conciliado_en`, `referencia_bancaria`, `revierte_a_id`. Es el libro de cada cuenta; solo se crea
desde Actions de pagos/transferencias.

**`transferencias_internas`** — `cuenta_origen_id`, `cuenta_destino_id` (FK `restrictOnDelete`,
distintas), `monto_centavos`, `fecha`, `motivo`, `estado`. Genera exactamente dos movimientos.

**`reembolsos`** — `pago_origen_id` (FK `restrictOnDelete`), `pago_salida_id` (FK único
`restrictOnDelete`), `nota_credito_id` (nullable), `monto_centavos`, `motivo` (`devolucion`,
`cancelacion`, `bonificacion`, `contracargo`, `otro`), `id_reembolso_pasarela` (único nullable),
`estado` (`solicitado`, `procesado`, `fallido`), `autorizado_por`. Sustituye a la tabla sugerida
`reembolsos_pago` de `docs/OPENPAY.md` §9.2.

**`presupuestos`** (presupuesto financiero, no cotización; las cotizaciones a clientes son
`cotizaciones` del módulo de ventas) — `periodo_financiero_id` (FK `restrictOnDelete`),
`categoria_financiera_id` (FK `restrictOnDelete`), `monto_centavos`, `notas`; único
`(periodo_financiero_id, categoria_financiera_id)`. Comparado contra real por
`IndicadoresFinancieros`.

Tablas de otros módulos referenciadas: `ventas`, `lineas_venta`, `notas_credito`,
`lineas_nota_credito`, `tasas_impuesto` (ventas); `compras`, `proveedores` (compras); `intentos_pago`,
`eventos_pasarela` (pagos). Toda FK financiera usa `restrictOnDelete`; ninguna usa `cascadeOnDelete`.

Permisos previstos (formato `modulo.recurso.accion`): `finanzas.pagos.registrar`,
`finanzas.pagos.cancelar` (sensible), `finanzas.reembolsos.autorizar` (sensible),
`finanzas.periodos.cerrar`, `finanzas.periodos.reabrir` (sensible), `finanzas.reportes.consultar`,
`finanzas.cuentas.administrar` (sensible).

## 14. Pruebas obligatorias

El detalle de cada caso (datos, registros, deltas e invariantes) está en `docs/FINANCIAL_SCENARIOS.md`
y se implementa como dataset de `tests/Feature/Finanzas/EscenariosTest.php`.

1. Venta de contado: ventas netas suben 1 vez, cobros suben 1 vez, CxC = 0.
2. Anticipo antes de entregar: ventas = 0, anticipos = monto; al entregar se aplica y ventas = total.
3. Webhook de cobro duplicado no crea un segundo pago (`clave_idempotencia`).
4. Compra a crédito + pago: CxP sube y baja; gasto operativo = 0 si es inventario; flujo = −pago.
5. Transferencia interna: flujo consolidado 0, resultados sin cambio, saldos por cuenta correctos.
6. Préstamo: principal no afecta resultados; intereses sí.
7. Reembolso total y parcial antes y después del reconocimiento (con y sin nota de crédito).
8. Descuento global prorrateado: Σ líneas = descuento exacto; IVA por línea half-up; total = Σ líneas.
9. Precio con impuesto incluido: total al centavo idéntico al mostrado.
10. Margen y markup con los números de §8.
11. Periodo cerrado rechaza creación/cancelación; reabrir exige permiso, motivo y deja auditoría.
12. Intentar borrar o editar importes de un registro financiero falla; cancelar crea reversa.
13. Sobreaplicación (pago o documento) rechazada, incluso con solicitudes concurrentes.
14. Dashboard y reporte devuelven los mismos valores (ambos vía `IndicadoresFinancieros`).
15. Límites de día comercial: un cobro a las 23:30 hora de Ciudad de México cae en ese día, no en el UTC siguiente.
16. Comprobante interno incluye la leyenda de no-CFDI.

## 15. Decisiones de implementación (bloque 4, núcleo comercial y financiero)

Precisiones tomadas al implementar; donde difieren del texto anterior, prevalecen estas.

1. **Ventas brutas** = Σ `lineas_venta.importe_bruto_centavos` (precio de lista sin impuestos × cantidad, ya
   redondeado por línea), no `cantidad × precio_unitario` recalculado: evita diferencias de redondeo entre
   reporte y documento.
2. **Movimientos financieros** son únicos por (origen, tipo): una transferencia genera exactamente dos
   (una `salida` en la cuenta de origen y una `entrada` en la de destino).
3. **Reversas**: la fila espejo nace con estado `cancelado` y saldo 0, folio original con sufijo `-R`, fecha del
   momento de la cancelación (periodo abierto) y `revierte_a_id` al original.
4. **Periodos** se crean de forma perezosa (`AsegurarPeriodoAbierto`) al registrar el primer hecho del mes.
5. **Reembolsos** se registran como `procesado` en el mismo acto (el dinero sale al registrarse). La conciliación
   con la pasarela es responsabilidad de la integración de Openpay.
6. **Inventario a la fecha de corte** se calcula con `movimientos_inventario.created_at < corte`.
7. La entrada por devolución del cliente se registra con el tipo de inventario existente `devolucion_cliente`
   (el documento de escenarios lo llama `entrada_devolucion`) y entra al CPP vigente, no al costo de la salida
   original (limitación conocida del servicio de inventario).
8. **Margen en reportes**: los agregados (costo de ventas, utilidad bruta) viajan con `finanzas.reportes.consultar`;
   el porcentaje de margen solo con `comercial.margenes.consultar`; costo por línea solo con
   `comercial.costos.consultar`. Los comprobantes nunca llevan costos.
9. **Depreciación** devuelve 0 hasta que exista el módulo de maquinaria.
10. **CxP de una recepción de compra** no se cancela (`CancelarDocumentoSaldo::esDeRecepcionCompra`): el inventario
    recibido seguiría como activo sin pasivo. La vía correcta es una devolución al proveedor (salida
    `devolucion_proveedor` + nota del proveedor como CxP negativa), **aún no implementada**; mientras tanto la CxP
    solo se liquida con pagos.
11. **Cobro desde el documento de una venta** (`DocumentoSaldoController::pagar`) pasa el pedido de la venta: el
    estado de pago del pedido se actualiza y el excedente queda como anticipo del pedido (lo aplica la siguiente
    entrega parcial), no como saldo a favor suelto.
12. **Cierre de periodo** (§10) rechaza: pagos registrados del periodo con saldo sin aplicar que no sean anticipos
    identificados (cobros sin pedido ni cliente, pagos de otro tipo sin aplicar) y eventos de la pasarela en error
    fechados en el periodo.
13. **Costo por línea en reportes de ventas**: se agregan todas las salidas `venta:{id}:linea:{linea}` y
    `…:componente:{c}` (paquetes) por el prefijo de la línea; cuadra con `IndicadoresFinancieros::costoVentas`
    salvo las reposiciones de garantía/devolución, que son costo de ventas sin línea de venta.
14. **Garantías**: cantidad reclamable = garantizada − acreditada con nota de crédito (devoluciones, cancelación de
    ticket, garantía resuelta con nota) − en devolución en curso − ya repuesta por garantía; una venta de mostrador
    cancelada anula la garantía. Se calcula al reclamar y al resolver (no hay columna de estado en `garantias`).

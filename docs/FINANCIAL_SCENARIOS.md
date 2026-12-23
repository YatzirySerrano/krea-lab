# Escenarios financieros verificables — KREA LAB

Documento **vinculante** previo a la implementación de finanzas (2026-12-02). Traduce
`docs/FINANCIAL_RULES.md`, `docs/PRODUCTION.md` y `docs/OPENPAY.md` §9 a casos concretos con importes,
registros esperados por tabla, efecto en indicadores e invariantes. Cada escenario será una entrada del
dataset de `tests/Feature/Finanzas/EscenariosTest.php` (aún no existe). Si una implementación produce
registros o deltas distintos a los de aquí, la implementación está mal o este documento se corrige
primero con una decisión explícita.

> Reglas **gerenciales** internas. No determinan obligaciones fiscales. La tasa de 16 % usada en los
> ejemplos es un **ejemplo configurable** (`tasas_impuesto`), no una afirmación sobre el impuesto
> aplicable. Todos los importes son ilustrativos.

---

## 1. Política gerencial de reconocimiento de ingresos

**KREA LAB reconoce el ingreso cuando entrega lo vendido** (`docs/FINANCIAL_RULES.md` §3): al pasar el
pedido o la línea a `entregado` se crea la `venta` con `reconocida_en`, se registra la salida de
inventario (`salida_venta`, costo de ventas) en el mismo momento y se aplican los anticipos. Todo
dinero recibido antes es **anticipo** (pasivo) y todo dinero devuelto antes es reducción de anticipo;
después de la entrega, cualquier devolución o bonificación es una **nota de crédito** fechada cuando
ocurre, sin editar la venta. Ventas y utilidad se miden **sin impuestos**; cobros y flujo **con**
impuestos. Esta política es única: dashboard, reportes, exportaciones y API la obtienen de
`App\Services\Finanzas\IndicadoresFinancieros`, por lo que ningún reporte puede mostrar otra cifra.

### 1.1 Diferencia con el momento fiscal (CFDI e impuestos)

El momento gerencial **no** es el fiscal. La emisión de CFDI (de ingreso, de anticipo, complementos de
pago, notas de crédito fiscales) y la causación de impuestos pueden depender del cobro, de la
recepción de anticipos o de la emisión del comprobante, y no necesariamente de la entrega. Este
sistema **no emite CFDI** (`docs/FINANCIAL_RULES.md` §12) ni calcula obligaciones; las columnas de
impuesto solo permiten al contador conciliar. Todo tratamiento fiscal debe **confirmarlo el contador
del negocio**.

| Hecho                       | Gerencial (este sistema)                             | Fiscal (a confirmar con el contador)                   |
| --------------------------- | ---------------------------------------------------- | ------------------------------------------------------ |
| Cobro antes de entregar     | Anticipo (pasivo); no es venta                       | Puede requerir comprobante y causar impuestos al cobro |
| Entrega con saldo pendiente | Venta reconocida + CxC                               | Puede requerir comprobante y complementos al cobrar    |
| Devolución o bonificación   | Nota de crédito interna; reduce ventas netas         | Puede requerir CFDI de egreso                          |
| Comisión de pasarela        | Gasto operativo al conciliar                         | Deducibilidad e impuesto acreditable según comprobante |
| Maquinaria                  | Activo fijo; depreciación gerencial por horas de uso | Depreciación fiscal con sus propias tasas/reglas       |
| Merma                       | Gasto operativo del periodo                          | Requisitos de deducción propios                        |

## 2. Datos comunes de los escenarios

- Cuentas (`cuentas_financieras`): **CAJA** (`caja`), **BANCO** (`banco`), **OPENPAY** (`pasarela`).
- Producto **P** "Lámpara grabada": `precio_centavos = 116000` con `precio_incluye_impuestos = true`
  → base `round_half_up(116000 / 1.16) = 100000`, impuesto `16000`. Costo capitalizable (CPP del
  producto terminado) **40000** por unidad.
- Producto **Q** "Pieza FDM" (escenarios de producción): 120 g de filamento por unidad, merma 5 %,
  empaque 800 centavos; filamento a CPP **35.000000 centavos/g**.
- Comisión Openpay **ilustrativa** (no contractual; `docs/OPENPAY.md` §7): 3614 + impuesto 578 = 4192.
- Cada escenario parte de una base vacía salvo que indique "continúa de".
- Categorías financieras de ejemplo (`categorias_financieras`):

| `clave`                   | `tipo_resultado`   | `seccion_flujo`  |
| ------------------------- | ------------------ | ---------------- |
| `ventas_productos`        | `ingreso`          | `operacion`      |
| `anticipos_clientes`      | `pasivo`           | `operacion`      |
| `inventario_materiales`   | `inventario`       | `operacion`      |
| `comisiones_pasarela`     | `gasto_operativo`  | `operacion`      |
| `mermas`                  | `gasto_operativo`  | `ninguna`        |
| `depreciacion`            | `gasto_operativo`  | `ninguna`        |
| `maquinaria`              | `activo_fijo`      | `inversion`      |
| `prestamos_bancarios`     | `pasivo`           | `financiamiento` |
| `intereses_prestamos`     | `gasto_financiero` | `financiamiento` |
| `aportaciones_capital`    | `capital`          | `financiamiento` |
| `transferencias_internas` | `neutro`           | `ninguna`        |

**Leyenda de indicadores** (Δ en centavos; "—" = sin cambio):
**VN** ventas netas reconocidas · **Cob** cobros netos (cobros a clientes − reembolsos) · **F.op /
F.inv / F.fin** flujo de efectivo consolidado por sección · **CxC** · **Ant** anticipos y saldos a favor
· **CxP** · **Prés** préstamos por pagar · **UB** utilidad bruta · **GO** gastos operativos (incluye
mermas y depreciación) · **Inv** inventario valuado (incluye producción en proceso).

Notación de registros: **+** fila creada, **~** fila actualizada (solo estado/saldos permitidos por
`docs/FINANCIAL_RULES.md` §11). En `movimientos_inventario` la cantidad y `costo_total_centavos` llevan
signo; en `movimientos_financieros` el monto es positivo y el sentido lo da `tipo`.

## 3. Invariantes globales (se verifican al final de **cada** escenario)

1. **G1 – Fuente única:** VN se calcula solo de `ventas`/`notas_credito`; Cob solo de `pagos`; flujo
   solo de `movimientos_financieros`. Ningún pago cuenta como ingreso ni ninguna venta como dinero.
2. **G2 – Un pago, un movimiento:** cada `pago` tiene exactamente un `movimiento_financiero`
   (único `origen_type/origen_id`); cada `transferencia_interna`, exactamente dos.
3. **G3 – Saldos:** saldo de cada cuenta = inicial + Σ entradas − Σ salidas; Σ `aplicaciones_pago`
   activas de un pago ≤ su monto; de un documento ≤ `|total_centavos|`;
   `saldo_no_aplicado = monto − Σ aplicaciones − Σ reembolsos previos a la venta`.
4. **G4 – Identidad de flujo:** F.op calculado por la fórmula de `docs/FINANCIAL_RULES.md` §9 es igual
   al F.op real de `movimientos_financieros`.
5. **G5 – Inmutabilidad:** ningún registro financiero o de inventario se borra; importes y fechas no
   cambian (solo estado y saldos).
6. **G6 – Un solo servicio:** dashboard y reporte devuelven los mismos valores vía
   `IndicadoresFinancieros`.
7. **G7 – Atomicidad:** si cualquier paso de una operación falla, no queda ninguna fila parcial.

---

## 4. Escenarios

### E01 — Venta pagada inmediatamente en mostrador (POS)

**Hechos.** Se vende 1 P en mostrador, pago en efectivo 116000 (100000 + 16000), entrega inmediata.

**Registros esperados**

| Tabla                     | Fila                                                                                                                        |
| ------------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| `ventas`                  | + `pedido_id` NULL, `subtotal_centavos` 100000, `impuesto_centavos` 16000, `total_centavos` 116000, `reconocida_en` = ahora |
| `lineas_venta`            | + `cantidad` 1, `precio_unitario_centavos` 100000, `descuento_centavos` 0, subtotal 100000, impuesto 16000, total 116000    |
| `documentos_saldo`        | + `por_cobrar`, origen venta, `ventas_productos`, total 116000, `saldo_centavos` 0, `liquidado`                             |
| `pagos`                   | + `entrada`, `cobro_cliente`, CAJA, `efectivo`, `monto_centavos` 116000, `saldo_no_aplicado_centavos` 0                     |
| `aplicaciones_pago`       | + 116000 (pago → documento)                                                                                                 |
| `movimientos_financieros` | + CAJA `entrada` 116000, `ventas_productos`                                                                                 |
| `movimientos_inventario`  | + `salida_venta` P −1, `costo_total_centavos` −40000, clave `venta:{id}:linea:{linea_id}`                                   |

**Efecto en indicadores**

| VN      | Cob     | F.op    | F.inv | F.fin | CxC | Ant | CxP | Prés | UB     | GO  | Inv    |
| ------- | ------- | ------- | ----- | ----- | --- | --- | --- | ---- | ------ | --- | ------ |
| +100000 | +116000 | +116000 | —     | —     | —   | —   | —   | —    | +60000 | —   | −40000 |

**Invariantes**

- Exactamente 1 venta, 1 documento, 1 pago, 1 aplicación, 1 movimiento financiero, 1 salida de inventario.
- CxC del cliente = 0 y documento `liquidado` dentro de la misma transacción.
- Fórmula §9: 60000 + 40000 (−ΔInv) + 16000 (impuesto trasladado) = 116000 = F.op.
- El comprobante interno contiene "Este documento no es un comprobante fiscal digital (CFDI)."

**Prueba:** `'venta_pos_contado'`

### E02 — Venta en línea pagada inmediatamente (Openpay, tarjeta)

**Hechos.** Pedido en línea de 1 P por 116000. **T1:** Openpay confirma el cargo (`completed`
verificado con `GET /charges/{id}`). **T2:** el pedido se entrega días después, mismo periodo.

**Registros esperados**

| Momento | Tabla                     | Fila                                                                                                                                                                         |
| ------- | ------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| T1      | `eventos_pasarela`        | + `clave_idempotencia` = sha256(tipo\|id\|status\|fecha), `procesado`                                                                                                        |
| T1      | `intentos_pago`           | ~ `estado` `completado`, `confirmado_en`                                                                                                                                     |
| T1      | `pagos`                   | + `entrada`, `cobro_cliente`, OPENPAY, `tarjeta`, 116000, `pedido_id`, `intento_pago_id`, `clave_idempotencia` `openpay:{intento.uuid}`, `saldo_no_aplicado_centavos` 116000 |
| T1      | `movimientos_financieros` | + OPENPAY `entrada` 116000, `anticipos_clientes`                                                                                                                             |
| T2      | `ventas` / `lineas_venta` | + igual que E01, con `pedido_id`                                                                                                                                             |
| T2      | `documentos_saldo`        | + `por_cobrar` 116000 → ~ saldo 0, `liquidado`                                                                                                                               |
| T2      | `aplicaciones_pago`       | + 116000 (anticipo → documento)                                                                                                                                              |
| T2      | `pagos`                   | ~ `saldo_no_aplicado_centavos` 116000 → 0                                                                                                                                    |
| T2      | `movimientos_inventario`  | + `salida_venta` −1, −40000                                                                                                                                                  |

**Efecto en indicadores**

| Momento | VN      | Cob     | F.op    | F.inv | F.fin | CxC | Ant     | CxP | Prés | UB     | GO  | Inv    |
| ------- | ------- | ------- | ------- | ----- | ----- | --- | ------- | --- | ---- | ------ | --- | ------ |
| T1      | —       | +116000 | +116000 | —     | —     | —   | +116000 | —   | —    | —      | —   | —      |
| T2      | +100000 | —       | —       | —     | —     | —   | −116000 | —   | —    | +60000 | —   | −40000 |

**Invariantes**

- Antes de T2: Σ ventas del pedido = 0 y no existe documento por cobrar del pedido.
- Idempotencia: reprocesar el mismo webhook, recibir otro evento del mismo cargo con distinta
  `event_date` o confirmar también por el regreso 3DS no crea un segundo `pago` ni movimiento
  (`clave_idempotencia` e `intento_pago_id` únicos).
- T2 no crea movimiento financiero (el dinero ya entró en T1).
- El pago se registra por el **bruto** (116000); la comisión es E14.

**Prueba:** `'venta_en_linea_pagada_openpay'`

### E03 — Pedido con anticipo

**Hechos.** Pedido de 1 P por 116000. El cliente transfiere un anticipo de 58000 a BANCO.

**Registros esperados**

| Tabla                     | Fila                                                                                                         |
| ------------------------- | ------------------------------------------------------------------------------------------------------------ |
| `pedidos`                 | ~ estado de pago `anticipo` (dimensión de pago del pedido)                                                   |
| `pagos`                   | + `entrada`, `cobro_cliente`, BANCO, `transferencia`, 58000, `pedido_id`, `saldo_no_aplicado_centavos` 58000 |
| `movimientos_financieros` | + BANCO `entrada` 58000, `anticipos_clientes`                                                                |

**Efecto en indicadores**

| VN  | Cob    | F.op   | F.inv | F.fin | CxC | Ant    | CxP | Prés | UB  | GO  | Inv |
| --- | ------ | ------ | ----- | ----- | --- | ------ | --- | ---- | --- | --- | --- |
| —   | +58000 | +58000 | —     | —     | —   | +58000 | —   | —    | —   | —   | —   |

**Invariantes**

- Σ movimientos de ingreso (ventas) del pedido = 0 antes de la entrega.
- No existe `aplicaciones_pago` del pago mientras el pedido no se entregue.
- Anticipos = Σ `saldo_no_aplicado_centavos` = 58000.

**Prueba:** `'pedido_con_anticipo'`

### E04 — Pedido con saldo pendiente

**Hechos.** Continúa de E03. **T2:** se entrega el pedido con 58000 pendientes (vencimiento a 15 días).
**T3:** el cliente paga 58000 en efectivo en CAJA.

**Registros esperados**

| Momento | Tabla                     | Fila                                                                           |
| ------- | ------------------------- | ------------------------------------------------------------------------------ |
| T2      | `ventas` / `lineas_venta` | + 100000 / 16000 / 116000                                                      |
| T2      | `documentos_saldo`        | + `por_cobrar` 116000, `fecha_vencimiento` +15 días → ~ saldo 58000, `parcial` |
| T2      | `aplicaciones_pago`       | + 58000 (anticipo de E03)                                                      |
| T2      | `pagos` (E03)             | ~ `saldo_no_aplicado_centavos` 58000 → 0                                       |
| T2      | `movimientos_inventario`  | + `salida_venta` −1, −40000                                                    |
| T3      | `pagos`                   | + `entrada`, `cobro_cliente`, CAJA, 58000, `saldo_no_aplicado` 0               |
| T3      | `aplicaciones_pago`       | + 58000 → documento ~ saldo 0, `liquidado`                                     |
| T3      | `movimientos_financieros` | + CAJA `entrada` 58000, `ventas_productos`                                     |

**Efecto en indicadores**

| Momento | VN      | Cob    | F.op   | F.inv | F.fin | CxC    | Ant    | CxP | Prés | UB     | GO  | Inv    |
| ------- | ------- | ------ | ------ | ----- | ----- | ------ | ------ | --- | ---- | ------ | --- | ------ |
| T2      | +100000 | —      | —      | —     | —     | +58000 | −58000 | —   | —    | +60000 | —   | −40000 |
| T3      | —       | +58000 | +58000 | —     | —     | −58000 | —      | —   | —    | —      | —   | —      |

**Invariantes**

- Los anticipos se aplican automáticamente al reconocer, en orden de `fecha_pago`.
- Fórmula §9 en T2: 60000 + 40000 − 58000 (ΔCxC) − 58000 (ΔAnt) + 16000 = 0 = F.op.
- Un cobro en T3 mayor al saldo no sobreaplica: el excedente queda como saldo a favor (`saldo_no_aplicado`).
- E03 + E04 producen exactamente los mismos totales que E01 (ver §5).

**Prueba:** `'pedido_con_saldo_pendiente'`

### E05 — Pedido pagado antes de fabricar

**Hechos.** Pedido de 1 P (producto fabricado sobre pedido) pagado completo con Openpay (T1, como E02
T1). **T2:** la OP consume material y empaque por 40000 y termina con 1 unidad aprobada. **T3:** entrega.

**Registros esperados**

| Momento | Tabla                                 | Fila                                                                                     |
| ------- | ------------------------------------- | ---------------------------------------------------------------------------------------- |
| T1      | `pagos`, `movimientos_financieros`    | como E02 T1 (`saldo_no_aplicado` 116000)                                                 |
| T2      | `ordenes_produccion`                  | + `origen` `linea_pedido`, (`linea_pedido_id`, `numero_division` 1) → `terminada`        |
| T2      | `movimientos_inventario`              | + `consumo_produccion` −40000 (componentes); + `entrada_producto_terminado` P +1, +40000 |
| T2      | `consumos_orden_produccion`           | + por componente, Σ `costo_total_centavos` 40000                                         |
| T2      | `ventas`, `documentos_saldo`, `pagos` | **sin cambios**                                                                          |
| T3      | como E02 T2                           | venta, documento, aplicación 116000, `salida_venta` −40000                               |

**Efecto en indicadores**

| Momento | VN      | Cob     | F.op    | F.inv | F.fin | CxC | Ant     | CxP | Prés | UB     | GO  | Inv    |
| ------- | ------- | ------- | ------- | ----- | ----- | --- | ------- | --- | ---- | ------ | --- | ------ |
| T1      | —       | +116000 | +116000 | —     | —     | —   | +116000 | —   | —    | —      | —   | —      |
| T2      | —       | —       | —       | —     | —     | —   | —       | —   | —    | —      | —   | —      |
| T3      | +100000 | —       | —       | —     | —     | —   | −116000 | —   | —    | +60000 | —   | −40000 |

**Invariantes**

- Terminar la OP **no** crea venta: el ingreso del pedido sigue en 0 hasta T3.
- Fabricar no cambia el inventario total (material → producción en proceso → producto terminado).
- Crear la OP dos veces para la misma línea devuelve la misma OP (`docs/PRODUCTION.md` §1.1).
- Ingreso y costo de ventas caen en el mismo periodo (T3).

**Prueba:** `'pedido_pagado_antes_de_fabricar'`

### E06 — Entrega posterior al cobro (cruce de periodo)

**Hechos.** Cobro Openpay de 116000 el 2026-11-28 a las 23:30 hora de Ciudad de México
(2026-11-29 05:30 UTC). Noviembre se cierra. Entrega el 2026-12-03.

**Registros esperados**

| Momento | Tabla                                                                       | Fila                                                   |
| ------- | --------------------------------------------------------------------------- | ------------------------------------------------------ |
| Nov     | `pagos`, `movimientos_financieros`                                          | como E02 T1; `periodo_financiero_id` = noviembre       |
| Cierre  | `periodos_financieros`                                                      | ~ noviembre `cerrado`; `resumen` con Ant 116000 y VN 0 |
| Dic     | `ventas`, `documentos_saldo`, `aplicaciones_pago`, `movimientos_inventario` | como E02 T2; periodo y `aplicado_en` = diciembre       |

**Efecto en indicadores**

| Periodo   | VN      | Cob     | F.op    | F.inv | F.fin | CxC | Ant     | CxP | Prés | UB     | GO  | Inv    |
| --------- | ------- | ------- | ------- | ----- | ----- | --- | ------- | --- | ---- | ------ | --- | ------ |
| Noviembre | —       | +116000 | +116000 | —     | —     | —   | +116000 | —   | —    | —      | —   | —      |
| Diciembre | +100000 | —       | —       | —     | —     | —   | −116000 | —   | —    | +60000 | —   | −40000 |

**Invariantes**

- El cobro cae en el día comercial 2026-11-28 (no en el 29 UTC).
- Aplicar en diciembre un pago de un periodo cerrado está permitido (la aplicación pertenece al periodo
  de `aplicado_en`) y no altera la instantánea de noviembre.
- Reportes de noviembre: VN 0, Cob 116000. De diciembre: VN 100000, Cob 0.

**Prueba:** `'entrega_posterior_al_cobro_cruza_periodo'`

### E07 — Cancelación antes del cobro

**Hechos.** Pedido de 1 P confirmado (reservas activas) y con un intento en tienda pendiente; se
cancela antes de pagar. **Variante B:** la OP ya estaba `en_proceso` con 40000 consumidos.

**Registros esperados**

| Tabla                       | Fila                                                                                 |
| --------------------------- | ------------------------------------------------------------------------------------ |
| `pedidos`                   | ~ `cancelado`                                                                        |
| `reservas_inventario`       | ~ `liberada`                                                                         |
| `intentos_pago`             | ~ cancelado/expirado por nuestra regla (`docs/OPENPAY.md` §4.2)                      |
| finanzas                    | **ninguna fila** en `ventas`, `documentos_saldo`, `pagos`, `movimientos_financieros` |
| B: `ordenes_produccion`     | ~ `cancelada` (permiso `produccion.ordenes.cancelar_en_proceso`)                     |
| B: `movimientos_inventario` | + `merma` −40000, clave `op:{id}:merma:1` (ver E21)                                  |

**Efecto en indicadores**

| Variante | VN  | Cob | F.op | F.inv | F.fin | CxC | Ant | CxP | Prés | UB  | GO     | Inv    |
| -------- | --- | --- | ---- | ----- | ----- | --- | --- | --- | ---- | --- | ------ | ------ |
| A        | —   | —   | —    | —     | —     | —   | —   | —   | —    | —   | —      | —      |
| B        | —   | —   | —    | —     | —     | —   | —   | —   | —    | —   | +40000 | −40000 |

**Invariantes**

- Disponible = existencia − reservas vuelve al valor previo a la confirmación.
- Un pago en tienda que llega **después** de cancelar se registra como `pago` con saldo no aplicado
  (saldo a favor) y alerta; nunca crea venta.

**Prueba:** `'cancelacion_antes_del_cobro'`

### E08 — Cancelación después del cobro (antes de entregar)

**Hechos.** Pedido de 1 P pagado con Openpay 116000 (como E02 T1); se cancela. **A:** el cliente deja
saldo a favor. **B:** se reembolsa (→ E09-A). **C:** se cobra un cargo por cancelación autorizado de
11600 (10000 + 1600) y el resto queda como saldo a favor.

**Registros esperados**

| Variante | Tabla                     | Fila                                                     |
| -------- | ------------------------- | -------------------------------------------------------- |
| A, B, C  | `pedidos`                 | ~ `cancelado`; reservas liberadas                        |
| A        | `pagos`                   | sin cambios (`saldo_no_aplicado` 116000 = saldo a favor) |
| C        | `ventas` / `lineas_venta` | + concepto `cargo_cancelacion` 10000 / 1600 / 11600      |
| C        | `documentos_saldo`        | + `por_cobrar` 11600 → `liquidado`                       |
| C        | `aplicaciones_pago`       | + 11600; `pagos` ~ `saldo_no_aplicado` 116000 → 104400   |

**Efecto en indicadores (al cancelar)**

| Variante | VN     | Cob | F.op | F.inv | F.fin | CxC | Ant    | CxP | Prés | UB     | GO  | Inv |
| -------- | ------ | --- | ---- | ----- | ----- | --- | ------ | --- | ---- | ------ | --- | --- |
| A        | —      | —   | —    | —     | —     | —   | —      | —   | —    | —      | —   | —   |
| C        | +10000 | —   | —    | —     | —     | —   | −11600 | —   | —    | +10000 | —   | —   |

**Invariantes**

- Cancelar nunca convierte un anticipo en ingreso; solo una venta explícita `cargo_cancelacion` con
  autorización lo hace.
- El saldo a favor sigue en Anticipos hasta reembolsarse o aplicarse a otro pedido del mismo cliente.

**Prueba:** `'cancelacion_despues_del_cobro'`

### E09 — Reembolso total

**A. Antes del reconocimiento** (continúa de E08-B, pago Openpay de 116000 sin aplicar).

| Tabla                     | Fila                                                                                                                                                 |
| ------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| `reembolsos`              | + `pago_origen_id`, `pago_salida_id`, `nota_credito_id` NULL, 116000, `motivo` `cancelacion`, `id_reembolso_pasarela`, `procesado`, `autorizado_por` |
| `pagos`                   | + `salida`, `reembolso_cliente`, OPENPAY, 116000, `saldo_no_aplicado` 0; pago origen ~ `saldo_no_aplicado` 116000 → 0                                |
| `movimientos_financieros` | + OPENPAY `salida` 116000, `anticipos_clientes`                                                                                                      |

**B. Después del reconocimiento** (continúa de E02; devolución con mercancía revendible).

| Momento | Tabla                                   | Fila                                                                                      |
| ------- | --------------------------------------- | ----------------------------------------------------------------------------------------- |
| T1      | `notas_credito` / `lineas_nota_credito` | + ligada a la venta, `motivo` `devolucion`; subtotal 100000, impuesto 16000, total 116000 |
| T1      | `documentos_saldo`                      | + `por_cobrar`, origen nota de crédito, total −116000, saldo −116000                      |
| T1      | `movimientos_inventario`                | + `entrada_devolucion` P +1, +40000 (costo con el que salió)                              |
| T2      | `reembolsos`                            | + `nota_credito_id`, 116000, `motivo` `devolucion`                                        |
| T2      | `pagos`                                 | + `salida`, `reembolso_cliente`, OPENPAY, 116000                                          |
| T2      | `aplicaciones_pago`                     | + 116000 (pago de salida → documento negativo) → saldo 0, `liquidado`                     |
| T2      | `movimientos_financieros`               | + OPENPAY `salida` 116000, `ventas_productos`                                             |

**Efecto en indicadores**

| Caso | VN      | Cob     | F.op    | F.inv | F.fin | CxC     | Ant     | CxP | Prés | UB     | GO  | Inv    |
| ---- | ------- | ------- | ------- | ----- | ----- | ------- | ------- | --- | ---- | ------ | --- | ------ |
| A    | —       | −116000 | −116000 | —     | —     | —       | −116000 | —   | —    | —      | —   | —      |
| B T1 | −100000 | —       | —       | —     | —     | −116000 | —       | —   | —    | −60000 | —   | +40000 |
| B T2 | —       | −116000 | −116000 | —     | —     | +116000 | —       | —   | —    | —      | —   | —      |

**Invariantes**

- A: reembolso ≤ `saldo_no_aplicado` del pago origen; sin efecto en resultados.
- B: un reembolso después de reconocer **sin** nota de crédito previa por el mismo importe se rechaza.
- B: la venta original no cambia (importes ni estado); la reducción cae en la fecha de la nota de crédito.
- Σ reembolsos de un pago ≤ su monto; reintentar la solicitud o recibir `charge.refunded` duplicado no
  crea otro reembolso (`id_reembolso_pasarela` y `pago_salida_id` únicos).
- Variante no revendible: además `merma` −40000 → GO +40000 e Inv neto 0.

**Prueba:** `'reembolso_total_antes_del_reconocimiento'`, `'reembolso_total_por_devolucion'`

### E10 — Reembolso parcial

**A. Después del reconocimiento** (continúa de E02): bonificación de 34800 (30000 + 4800) sin devolver
mercancía.

| Tabla                                   | Fila                                                             |
| --------------------------------------- | ---------------------------------------------------------------- |
| `notas_credito` / `lineas_nota_credito` | + `motivo` `bonificacion`, 30000 / 4800 / 34800                  |
| `documentos_saldo`                      | + `por_cobrar` −34800 → ~ saldo 0 tras aplicar                   |
| `reembolsos`                            | + 34800, `motivo` `bonificacion`, `nota_credito_id`              |
| `pagos` / `aplicaciones_pago`           | + `salida` `reembolso_cliente` OPENPAY 34800; + aplicación 34800 |
| `movimientos_financieros`               | + OPENPAY `salida` 34800                                         |

**B. Antes del reconocimiento:** pedido pagado 116000 (E02 T1); antes de entregar se acuerda un
descuento de 34800 (30000 base) en la línea y se reembolsa. Al entregar, la venta lleva
`descuento_centavos` 30000: ventas brutas 100000, descuentos 30000, impuesto 11200, total 81200.

| Momento   | Tabla                                                             | Fila                                                                          |
| --------- | ----------------------------------------------------------------- | ----------------------------------------------------------------------------- |
| Reembolso | `reembolsos`, `pagos`, `movimientos_financieros`                  | + 34800 sin nota de crédito; pago origen ~ `saldo_no_aplicado` 116000 → 81200 |
| Entrega   | `ventas`, `lineas_venta`, `documentos_saldo`, `aplicaciones_pago` | + venta 70000 / 11200 / 81200; aplicación 81200                               |
| Entrega   | `movimientos_inventario`                                          | + `salida_venta` −40000                                                       |

**Efecto en indicadores**

| Caso        | VN     | Cob    | F.op   | F.inv | F.fin | CxC | Ant    | CxP | Prés | UB     | GO  | Inv    |
| ----------- | ------ | ------ | ------ | ----- | ----- | --- | ------ | --- | ---- | ------ | --- | ------ |
| A (neto)    | −30000 | −34800 | −34800 | —     | —     | —   | —      | —   | —    | −30000 | —   | —      |
| B reembolso | —      | −34800 | −34800 | —     | —     | —   | −34800 | —   | —    | —      | —   | —      |
| B entrega   | +70000 | —      | —      | —     | —     | —   | −81200 | —   | —    | +30000 | —   | −40000 |

**Invariantes**

- A y B terminan con los mismos totales (VN 70000, Cob 81200, UB 30000) por caminos distintos (§5).
- Varios reembolsos parciales de un pago suman ≤ su monto; en Openpay quedan bloqueados en 1 por cargo
  hasta verificarlo en sandbox (`docs/OPENPAY.md` §6.1).
- En B, el impuesto de la línea se recalcula half-up sobre la base con descuento; total = Σ líneas.

**Prueba:** `'reembolso_parcial_bonificacion'`, `'reembolso_parcial_antes_de_entregar'`

### E11 — Compra de materiales (orden de compra)

**Hechos.** Se emite una orden de compra por 10 000 g de filamento a 35 centavos/g: 350000 + 56000 = 406000.

| Tabla                 | Fila                                                                                                 |
| --------------------- | ---------------------------------------------------------------------------------------------------- |
| `compras`             | + `estado` `enviada`, proveedor, total estimado 406000                                               |
| finanzas e inventario | **ninguna fila** en `documentos_saldo`, `pagos`, `movimientos_inventario`, `movimientos_financieros` |

**Efecto en indicadores:** todos "—".

**Invariantes**

- La orden de compra es compromiso: CxP, inventario y gastos no cambian.
- Cancelar la orden de compra no genera reversas.

**Prueba:** `'orden_de_compra_sin_efecto_financiero'`

### E12 — Recepción de materiales

**Hechos.** Continúa de E11; se reciben los 10 000 g. Existencia previa: 2 000 g a CPP 40.000000.

| Tabla                    | Fila                                                                                                                         |
| ------------------------ | ---------------------------------------------------------------------------------------------------------------------------- |
| `movimientos_inventario` | + `entrada_compra` +10000 g, `costo_unitario_centavos` 35.000000, `costo_total_centavos` +350000, `cpp_resultante` 35.833333 |
| `documentos_saldo`       | + `por_pagar`, origen compra, `inventario_materiales`, 350000 / 56000 / 406000, saldo 406000, `pendiente`                    |
| `compras`                | ~ `estado` `recibida`                                                                                                        |

CPP = (2000 × 40 + 10000 × 35) / 12000 = 430000 / 12000 = 35.833333 (BCMath, escala 6).

**Efecto en indicadores**

| VN  | Cob | F.op | F.inv | F.fin | CxC | Ant | CxP     | Prés | UB  | GO  | Inv     |
| --- | --- | ---- | ----- | ----- | --- | --- | ------- | ---- | --- | --- | ------- |
| —   | —   | —    | —     | —     | —   | —   | +406000 | —    | —   | —   | +350000 |

**Invariantes**

- Gastos operativos = 0: la compra de inventario es activo, no gasto.
- Recepción parcial (6 000 g) genera documento por 210000 / 33600 / 243600; Σ documentos = Σ recibido.
- Reintentar la recepción no duplica movimiento ni documento (`clave_idempotencia` de la recepción).
- Fórmula §9: +406000 (ΔCxP) − 350000 (ΔInv) − 56000 (acreditable) = 0 = F.op.

**Prueba:** `'recepcion_de_materiales'`

### E13 — Pago posterior al proveedor

**Hechos.** Continúa de E12; se paga 406000 por transferencia desde BANCO.

| Tabla                     | Fila                                                         |
| ------------------------- | ------------------------------------------------------------ |
| `pagos`                   | + `salida`, `pago_proveedor`, BANCO, `transferencia`, 406000 |
| `aplicaciones_pago`       | + 406000 → documento ~ saldo 0, `liquidado`                  |
| `movimientos_financieros` | + BANCO `salida` 406000, `inventario_materiales`             |

**Efecto en indicadores**

| VN  | Cob | F.op    | F.inv | F.fin | CxC | Ant | CxP     | Prés | UB  | GO  | Inv |
| --- | --- | ------- | ----- | ----- | --- | --- | ------- | ---- | --- | --- | --- |
| —   | —   | −406000 | —     | —     | —   | —   | −406000 | —    | —   | —   | —   |

**Invariantes**

- El pago no es gasto ni toca inventario; la salida de efectivo ocurre una sola vez.
- Pago parcial de 200000 deja el documento `parcial` con saldo 206000.
- Sobrepago o pago concurrente que exceda el saldo se rechaza (`lockForUpdate`).

**Prueba:** `'pago_posterior_al_proveedor'`

### E14 — Comisión de Openpay

**Hechos.** Al conciliar el reporte de Openpay del cargo de E02: comisión 3614 + impuesto 578 = 4192,
descontada del saldo de OPENPAY.

| Tabla                     | Fila                                                                                       |
| ------------------------- | ------------------------------------------------------------------------------------------ |
| `documentos_saldo`        | + `por_pagar`, contraparte Openpay, `comisiones_pasarela`, 3614 / 578 / 4192 → `liquidado` |
| `pagos`                   | + `salida`, `pago_proveedor`, OPENPAY, 4192                                                |
| `aplicaciones_pago`       | + 4192                                                                                     |
| `movimientos_financieros` | + OPENPAY `salida` 4192, `comisiones_pasarela`                                             |

**Efecto en indicadores**

| VN  | Cob | F.op  | F.inv | F.fin | CxC | Ant | CxP | Prés | UB  | GO    | Inv |
| --- | --- | ----- | ----- | ----- | --- | --- | --- | ---- | --- | ----- | --- |
| —   | —   | −4192 | —     | —     | —   | —   | —   | —    | —   | +3614 | —   |

**Invariantes**

- El cobro de E02 sigue en 116000 (bruto); la comisión no reduce ventas ni cobros.
- La comisión estimada de `tarifas_costeo` nunca se registra como gasto ni entra al costo de producción.
- Una línea del reporte de conciliación se registra una sola vez (reconciliar dos veces no duplica).

**Prueba:** `'comision_openpay_al_conciliar'`

### E15 — Liquidación de Openpay a la cuenta bancaria

**Hechos.** Continúa de E02 + E14; Openpay deposita 111808 (116000 − 4192) en BANCO.

| Tabla                     | Fila                                                                            |
| ------------------------- | ------------------------------------------------------------------------------- |
| `transferencias_internas` | + OPENPAY → BANCO, 111808, `procesada`                                          |
| `movimientos_financieros` | + OPENPAY `salida` 111808; + BANCO `entrada` 111808 (`transferencias_internas`) |

**Efecto en indicadores:** consolidado todo "—". Por cuenta: OPENPAY −111808, BANCO +111808.

**Invariantes**

- Saldo de OPENPAY tras E02 + E14 + E15 = 0; BANCO = +111808.
- El depósito no es cobro ni ingreso; Cob del periodo sigue en 116000.
- Depósito ≠ Σ cobros − comisiones − reembolsos del lote → diferencia "por conciliar" que impide cerrar
  el periodo.

**Prueba:** `'liquidacion_openpay_a_banco'`

### E16 — Transferencia interna

**Hechos.** Se retiran 500000 de BANCO para fondo de CAJA.

| Tabla                     | Fila                                             |
| ------------------------- | ------------------------------------------------ |
| `transferencias_internas` | + BANCO → CAJA, 500000                           |
| `movimientos_financieros` | + BANCO `salida` 500000; + CAJA `entrada` 500000 |

**Efecto en indicadores:** todos "—" (consolidado). Por cuenta: BANCO −500000, CAJA +500000.

**Invariantes**

- Exactamente dos movimientos con el mismo monto y cuentas distintas (origen = destino se rechaza).
- Cancelar crea dos movimientos de reversa (`revierte_a_id`); no borra.

**Prueba:** `'transferencia_interna'`

### E17 — Aportación de capital

**Hechos.** La dueña aporta 10000000 a BANCO.

| Tabla                     | Fila                                                                                         |
| ------------------------- | -------------------------------------------------------------------------------------------- |
| `pagos`                   | + `entrada`, `aportacion_capital`, BANCO, 10000000, `saldo_no_aplicado` 0, contraparte socio |
| `movimientos_financieros` | + BANCO `entrada` 10000000, `aportaciones_capital`                                           |

**Efecto en indicadores**

| VN  | Cob | F.op | F.inv | F.fin     | CxC | Ant | CxP | Prés | UB  | GO  | Inv |
| --- | --- | ---- | ----- | --------- | --- | --- | --- | ---- | --- | --- | --- |
| —   | —   | —    | —     | +10000000 | —   | —   | —   | —    | —   | —   | —   |

**Invariantes**

- No es cobro, ingreso ni anticipo; no crea documento de saldo.

**Prueba:** `'aportacion_de_capital'`

### E18 — Préstamo (recepción, intereses, abono a capital)

**Hechos.** **T1:** el banco presta 5000000. **T2:** se devengan y pagan intereses del mes por 62500
(impuesto 0 en el ejemplo; el tratamiento de impuestos sobre intereses lo confirma el contador).
**T3:** abono a capital de 500000.

| Momento | Tabla                                                     | Fila                                                                                              |
| ------- | --------------------------------------------------------- | ------------------------------------------------------------------------------------------------- |
| T1      | `pagos`                                                   | + `entrada`, `financiamiento`, BANCO, 5000000, `saldo_no_aplicado` 0                              |
| T1      | `documentos_saldo`                                        | + `naturaleza` `prestamo`, origen = ese pago, `prestamos_bancarios`, total 5000000, saldo 5000000 |
| T1      | `movimientos_financieros`                                 | + BANCO `entrada` 5000000, `prestamos_bancarios`                                                  |
| T2      | `documentos_saldo`                                        | + `por_pagar`, `intereses_prestamos`, 62500 → `liquidado`                                         |
| T2      | `pagos` / `aplicaciones_pago` / `movimientos_financieros` | + `salida` `financiamiento` 62500; aplicación 62500; BANCO `salida` (`intereses_prestamos`)       |
| T3      | `pagos` / `aplicaciones_pago`                             | + `salida` `financiamiento` 500000; aplicación al préstamo → saldo 4500000, `parcial`             |
| T3      | `movimientos_financieros`                                 | + BANCO `salida` 500000, `prestamos_bancarios`                                                    |

**Efecto en indicadores** (resultado financiero = gasto financiero, fuera de GO)

| Momento | VN  | Cob | F.op | F.inv | F.fin    | CxC | Ant | CxP | Prés     | UB  | GO  | Inv | Res. financiero |
| ------- | --- | --- | ---- | ----- | -------- | --- | --- | --- | -------- | --- | --- | --- | --------------- |
| T1      | —   | —   | —    | —     | +5000000 | —   | —   | —   | +5000000 | —   | —   | —   | —               |
| T2      | —   | —   | —    | —     | −62500   | —   | —   | —   | —        | —   | —   | —   | −62500          |
| T3      | —   | —   | —    | —     | −500000  | —   | —   | —   | −500000  | —   | —   | —   | —               |

**Invariantes**

- El principal nunca entra a resultados; los intereses nunca reducen el saldo del préstamo.
- El préstamo no aparece en CxP (se reporta en Préstamos por pagar).
- Un pago de financiamiento no puede aplicarse a documentos de otra `seccion_flujo`.

**Prueba:** `'prestamo_recepcion_intereses_y_abono'`

### E19 — Compra de maquinaria (activo y depreciación)

**Hechos.** **T1:** láser CO2 por 1500000 + 240000 = 1740000, pagado de contado desde BANCO; valor
residual 150000, vida útil 5 000 h. **T2:** cierre de mes con 100 h de uso registradas.

| Momento | Tabla                         | Fila                                                                                             |
| ------- | ----------------------------- | ------------------------------------------------------------------------------------------------ |
| T1      | `documentos_saldo`            | + `por_pagar`, `maquinaria`, 1500000 / 240000 / 1740000 → `liquidado`                            |
| T1      | `pagos` / `aplicaciones_pago` | + `salida` `pago_proveedor` BANCO 1740000; aplicación 1740000                                    |
| T1      | `movimientos_financieros`     | + BANCO `salida` 1740000, `maquinaria` (inversión)                                               |
| T1      | `maquinas`                    | + `costo_adquisicion_centavos` 1500000, `valor_residual_centavos` 150000, `vida_util_horas` 5000 |
| T2      | `registros_uso_maquina`       | ya existen por las OP (Σ 6000 min)                                                               |
| T2      | `periodos_financieros`        | ~ `resumen` con depreciación 100 × (1350000 / 5000) = 27000                                      |

**Efecto en indicadores**

| Momento | VN  | Cob | F.op | F.inv    | F.fin | CxC | Ant | CxP | Prés | UB  | GO     | Inv |
| ------- | --- | --- | ---- | -------- | ----- | --- | --- | --- | ---- | --- | ------ | --- |
| T1      | —   | —   | —    | −1740000 | —     | —   | —   | —   | —    | —   | —      | —   |
| T2      | —   | —   | —    | —        | —     | —   | —   | —   | —    | —   | +27000 | —   |

**Invariantes**

- La compra no es gasto del periodo; su impuesto acreditable no se resta en F.op (va con el pago en inversión).
- La depreciación no crea documento, pago ni movimiento financiero; Σ depreciación ≤ costo − residual.
- La depreciación no entra al costo de ventas ni al inventario (`docs/PRODUCTION.md` §5.3).

**Prueba:** `'compra_de_maquinaria_y_depreciacion'`

### E20 — Consumo de inventario (producción)

**Hechos.** OP de 10 Q. Al iniciar: consumo estimado de filamento 10 × 120 × 1.05 = 1 260 g a CPP
35.000000 = 44100 y 10 empaques a 800 = 8000. Al cierre el consumo real de filamento es 1 300 g.

| Momento | Tabla                       | Fila                                                                                     |
| ------- | --------------------------- | ---------------------------------------------------------------------------------------- |
| Inicio  | `movimientos_inventario`    | + `consumo_produccion` filamento −1260 g, −44100; + empaque −10, −8000                   |
| Inicio  | `consumos_orden_produccion` | + 2 filas (`cantidad_estimada`, `costo_unitario_centavos` = CPP, `costo_total_centavos`) |
| Cierre  | `movimientos_inventario`    | + `ajuste_consumo_produccion` filamento −40 g, −1400                                     |
| Cierre  | `consumos_orden_produccion` | ~ `cantidad_real` 1300, `costo_total_centavos` 45500                                     |

**Efecto en indicadores:** todos "—". Las existencias de material bajan 53500 y la producción en
proceso sube 53500; el inventario total no cambia.

**Invariantes**

- El consumo no es gasto ni costo de ventas.
- Reintentar el inicio no duplica consumos (`op:{id}:consumo:{componente_id}`).
- Las salidas usan el CPP vigente y no lo modifican; existencias negativas se rechazan.

**Prueba:** `'consumo_de_inventario_en_produccion'`

### E21 — Merma

**Hechos.** **A (almacén):** una lámina de acrílico dañada, CPP 12000. **B (producción):** la OP de E20
se cancela en proceso con 53500 consumidos.

| Variante | Tabla                    | Fila                                                              |
| -------- | ------------------------ | ----------------------------------------------------------------- |
| A        | `movimientos_inventario` | + `merma` −1 lámina, −12000, con motivo                           |
| B        | `ordenes_produccion`     | ~ `cancelada`                                                     |
| B        | `movimientos_inventario` | + `merma` −53500 (producción en proceso), clave `op:{id}:merma:1` |

**Efecto en indicadores**

| Variante | VN  | Cob | F.op | F.inv | F.fin | CxC | Ant | CxP | Prés | UB  | GO     | Inv    |
| -------- | --- | --- | ---- | ----- | ----- | --- | --- | --- | ---- | --- | ------ | ------ |
| A        | —   | —   | —    | —     | —     | —   | —   | —   | —    | —   | +12000 | −12000 |
| B        | —   | —   | —    | —     | —     | —   | —   | —   | —    | —   | +53500 | −53500 |

**Invariantes**

- La merma no crea documento de saldo ni movimiento financiero y no entra al costo de ventas.
- La merma **normal** (5 % de receta) va en el costo del producto terminado, no en GO.
- Fórmula §9: −12000 (GO) + 12000 (−ΔInv) = 0 = F.op.

**Prueba:** `'merma_de_almacen_y_de_produccion'`

### E22 — Costo de producción

**Hechos.** Continúa de E20 (sin la cancelación de E21-B): la OP termina con 10 unidades aprobadas.
Costo estándar gerencial adicional (máquina, mano de obra, indirectos) según `docs/PRODUCTION.md` §5.
Después se vende 1 Q de contado en CAJA a 11600 (10000 + 1600), como E01.

| Momento   | Tabla                    | Fila                                                                                                                                 |
| --------- | ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------ |
| Terminada | `movimientos_inventario` | + `entrada_producto_terminado` Q +10, costo +53500 (45500 + 8000), `costo_unitario_centavos` 5350.000000                             |
| Terminada | `ordenes_produccion`     | ~ `terminada`, `cantidad_aprobada` 10, `costo_real_*_centavos` (incluye máquina, mano de obra e indirectos solo como dato gerencial) |
| Venta     | como E01                 | venta 10000 / 1600 / 11600, documento, pago, aplicación, movimiento CAJA; `salida_venta` Q −1, −5350                                 |

**Efecto en indicadores**

| Momento   | VN     | Cob    | F.op   | F.inv | F.fin | CxC | Ant | CxP | Prés | UB    | GO  | Inv   |
| --------- | ------ | ------ | ------ | ----- | ----- | --- | --- | --- | ---- | ----- | --- | ----- |
| Terminada | —      | —      | —      | —     | —     | —   | —   | —   | —    | —     | —   | —     |
| Venta     | +10000 | +11600 | +11600 | —     | —     | —   | —   | —   | —    | +4650 | —   | −5350 |

**Invariantes**

- Entrada de producto terminado = Σ costo real capitalizable de consumos (material + empaque +
  insumos); producción en proceso de la OP queda en 0.
- Máquina, mano de obra e indirectos **no** entran al inventario ni al costo de ventas (ya están en
  gastos reales y en depreciación: sin doble conteo).
- "Margen de contribución estándar" (costo completo) y "utilidad bruta" (costo capitalizable) se
  reportan con etiquetas distintas.
- Las varianzas usan la instantánea estimada aunque cambien las tarifas.

**Prueba:** `'costo_de_produccion_capitalizable'`

---

## 5. Conciliación entre escenarios (prueba de no doble conteo)

Cada fila suma los deltas de una cadena completa. Las cadenas que representan **el mismo hecho
económico por caminos distintos deben dar totales idénticos**; las que se anulan deben dar cero.
La última columna comprueba la identidad de flujo de `docs/FINANCIAL_RULES.md` §9.

| Cadena                                          | VN     | Cob    | F.op    | CxC | Ant | CxP | UB    | GO   | Inv    | F.op por fórmula                       |
| ----------------------------------------------- | ------ | ------ | ------- | --- | --- | --- | ----- | ---- | ------ | -------------------------------------- |
| R1 E01 (contado POS)                            | 100000 | 116000 | 116000  | 0   | 0   | 0   | 60000 | 0    | −40000 | 60000 + 40000 + 16000 = 116000 ✔       |
| R2 E03 + E04 (anticipo + saldo)                 | 100000 | 116000 | 116000  | 0   | 0   | 0   | 60000 | 0    | −40000 | = R1 ✔                                 |
| R3 E02 (en línea)                               | 100000 | 116000 | 116000  | 0   | 0   | 0   | 60000 | 0    | −40000 | = R1 ✔                                 |
| R4 E06 (nov + dic)                              | 100000 | 116000 | 116000  | 0   | 0   | 0   | 60000 | 0    | −40000 | = R1 (repartido por periodo) ✔         |
| R5 E02 + E09-B (venta + devolución)             | 0      | 0      | 0       | 0   | 0   | 0   | 0     | 0    | 0      | 0 ✔                                    |
| R6 E08 + E09-A (pago + cancelación + reembolso) | 0      | 0      | 0       | 0   | 0   | 0   | 0     | 0    | 0      | 0 ✔                                    |
| R7 E02 + E10-A (venta + bonificación)           | 70000  | 81200  | 81200   | 0   | 0   | 0   | 30000 | 0    | −40000 | 30000 + 40000 + 11200 = 81200 ✔        |
| R8 E10-B (descuento antes de entregar)          | 70000  | 81200  | 81200   | 0   | 0   | 0   | 30000 | 0    | −40000 | = R7 ✔                                 |
| R9 E02 + E14 + E15 (ciclo Openpay)              | 100000 | 116000 | 111808  | 0   | 0   | 0   | 60000 | 3614 | −40000 | 56386 + 40000 + 16000 − 578 = 111808 ✔ |
| R10 E11 + E12 + E13 (compra completa)           | 0      | 0      | −406000 | 0   | 0   | 0   | 0     | 0    | 350000 | −350000 − 56000 = −406000 ✔            |
| R11 E20 + E22 (fabricar 10 Q)                   | 0      | 0      | 0       | 0   | 0   | 0   | 0     | 0    | 0      | 0 ✔                                    |
| R12 E16 + E15 (transferencias)                  | 0      | 0      | 0       | 0   | 0   | 0   | 0     | 0    | 0      | 0 ✔                                    |

Fuera de operación: E17 F.fin +10000000; E18 F.fin +5000000 − 62500 − 500000 = +4437500 con resultado
financiero −62500 (solo intereses); E19 F.inv −1740000 con GO +27000 por periodo (solo depreciación).

Reglas que la tabla demuestra:

- **Ingreso una sola vez:** en toda cadena de venta VN = Σ bases de `ventas` − Σ bases de notas de
  crédito, sin importar cuántos pagos, anticipos o aplicaciones hubo.
- **Dinero una sola vez:** Cob = Σ cobros − Σ reembolsos; las aplicaciones y las liquidaciones de
  Openpay no suman cobros.
- **Gasto una sola vez:** compras de inventario, maquinaria, consumos y producción no son GO; solo
  comisiones, mermas y depreciación (y el costo de ventas al entregar).

## 6. Estructura de la prueba futura

`tests/Feature/Finanzas/EscenariosTest.php` usará un dataset con las claves indicadas en cada
escenario. Cada caso: (1) prepara los datos comunes de §2 con factories, (2) ejecuta las Actions reales
(no inserta filas a mano), (3) compara los conteos y valores de filas de "Registros esperados",
(4) compara los deltas de `IndicadoresFinancieros` contra la tabla del escenario, (5) verifica las
invariantes del escenario y las globales de §3. Las cadenas de §5 se prueban como un segundo dataset
(`'conciliacion_r1'` … `'conciliacion_r12'`).

## 7. Estado de la prueba (bloque 4)

Implementada en `tests/Feature/Finanzas/EscenariosTest.php` (datasets por escenario y conciliación) con
`MundoFinanciero` (datos de §2, deltas e invariantes G2–G4). Ajustes respecto al texto:

- E13 (pago posterior al proveedor) usa los documentos por recepción parcial que genera `RegistrarDocumentoCompra`.
- Inventario previo de filamento y acrílico se registra en 2025, fuera del rango medido, para que R10 y G4 midan
  solo los hechos del escenario.
- Producción y maquinaria (ola 2, agente de producción): todos probados con las Actions reales.
    - `MundoFinanciero` agrega en 2025 dos productos fabricados sobre pedido con receta activa: **P** (material
      32000 + empaque 8000 = 40000 por pieza) y **Q** (120 g de filamento a CPP 35 con 5 % de merma + empaque 800).
    - E05 `'pedido_pagado_antes_de_fabricar'` ✔ — la OP de la línea es idempotente; terminarla no crea venta.
    - E07-B `'cancelacion_con_produccion_en_proceso'` ✔ — se cancela con `CancelarPedidoConProduccion`
      (cancela la OP en proceso y luego el pedido); merma −40000 con clave `op:{id}:merma:1`.
    - E19-T2 `'compra_de_maquinaria_y_depreciacion'` ✔ — 6 000 min de uso registrados = GO +27000, sin documento,
      pago ni movimiento financiero.
    - E20 `'consumo_de_inventario_en_produccion'` ✔ — no existe el tipo `ajuste_consumo_produccion`: el ajuste es un
      `consumo_produccion` con clave `op:{id}:ajuste:{componente}`. El consumo real (1 300 g) se registra con la OP
      en proceso (`registrarConsumoReal`), no al cierre, para que E21-B pueda cancelarla.
    - E21-B `'merma_de_almacen_y_de_produccion'` ✔ (incluye A) — la cancelación reintegra lo consumido y lo da de
      baja como `merma` desde el almacén (PRODUCTION.md §10); GO +53500, Inv −53500.
    - E22 `'produccion_terminada'` (terminación) y `'costo_de_produccion_capitalizable'` (terminación + venta) ✔ —
      no existe `entrada_producto_terminado`: la entrada es `entrada_produccion` con clave `op:{id}:entrada`,
      costo unitario 5350.000000.
    - R11 `'conciliacion_r11'` (E20 + terminación de E22) ✔ — todos los deltas en cero.
    - El inventario (`Inv`) incluye la producción en proceso (`IndicadoresFinancieros::produccionEnProceso`):
      consumir material no cambia el total.

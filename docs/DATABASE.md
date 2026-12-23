# Base de datos

**Motor oficial: MySQL 8.0** (`utf8mb4`, zona UTC). MariaDB no se considera equivalente y no está soportado.

Entorno verificado el 2026-12-02: servidor **MySQL 8.0.44** local en `127.0.0.1:8889` (`SELECT VERSION()`).
El cliente de línea de comandos instalado con Homebrew es de MariaDB 11.4; eso no afecta al servidor. Una nota
anterior que atribuía MariaDB al servidor era incorrecta: las validaciones de migraciones siempre corrieron en MySQL 8.0.44.

Pruebas automatizadas rápidas: SQLite en memoria (`phpunit.xml`). Transacciones, bloqueos (`lockForUpdate`),
restricciones, triggers e integridad financiera se validan además contra MySQL real con la suite marcada
`->group('mysql')` (ver `docs/TESTING.md`). Base aislada para validar migraciones:
base aislada `krea_lab_validacion`.

## Política de migraciones

Ver `CLAUDE.md` § Migraciones. Resumen: durante el desarrollo, una migración `create_…` por tabla y los cambios
se consolidan editándola. Después del primer despliegue, solo migraciones incrementales.

## Migraciones existentes

| Archivo                                                   | Tablas                                                                                                                 | Origen                        |
| --------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- | ----------------------------- |
| `0001_01_01_000000_create_users_table`                    | `users` (+ `activo`, `ultimo_acceso_en`), `password_reset_tokens`, `sessions`                                          | Laravel, ampliada             |
| `0001_01_01_000001_create_cache_table`                    | `cache`, `cache_locks`                                                                                                 | Laravel                       |
| `0001_01_01_000002_create_jobs_table`                     | `jobs`, `job_batches`, `failed_jobs`                                                                                   | Laravel                       |
| `2024_01_01_000000_create_passkeys_table`                 | `passkeys`                                                                                                             | Fortify                       |
| `2025_08_14_170933_add_two_factor_columns_to_users_table` | columnas 2FA en `users`                                                                                                | Fortify (se conserva intacta) |
| `2026_12_03_000738_create_permission_tables`              | `permissions` (+ `modulo`, `descripcion`, `es_sensible`), `roles` (+ `etiqueta`, `descripcion`, `es_sistema`), pivotes | Spatie, ampliada              |
| `2026_12_03_000746_create_registros_auditoria_table`      | `registros_auditoria`                                                                                                  | KREA LAB                      |
| `2026_12_03_000747_create_configuraciones_table`          | `configuraciones`                                                                                                      | KREA LAB                      |

## Entidades actuales

### `users`

Cuenta de acceso (clientes y personal). `activo` controla el acceso; un usuario inactivo pierde sesión en la
siguiente solicitud y sus sesiones de BD se eliminan al desactivarlo. No se eliminan usuarios con historial.
Futuro: `empleados.usuario_id` (nullable, único) y `clientes.usuario_id` (nullable) separarán persona/cuenta.

### `roles`, `permissions` y pivotes (Spatie)

- `permissions.name` único por guard; proviene exclusivamente de `CatalogoPermisos`.
- `roles.es_sistema`: roles protegidos (superadministrador, cliente). No editables ni eliminables.
- Pivotes con `cascadeOnDelete` (comportamiento del paquete). Un rol con usuarios no puede eliminarse (regla de aplicación).

### `registros_auditoria`

Inmutable (el modelo lanza excepción en update/delete). `usuario_id` → `users` con `nullOnDelete`; se guarda
`usuario_nombre` para conservar la trazabilidad. Índices: `created_at`, (`modulo`,`accion`),
(`entidad_tipo`,`entidad_id`), `id_correlacion`. Solo `created_at`.

### `configuraciones`

Valores escalares globales por (`grupo`,`clave`) único. `es_cifrado` para valores sensibles (cifrados con la
APP_KEY). Las estructuras con identidad propia (métodos de pago, almacenes, tarifas…) tendrán tablas dedicadas.
Solo se aceptan claves declaradas en `DefinicionesConfiguracion` (ver `docs/CONFIGURATION.md`).

## Fase 2 — catálogos, catálogo comercial, inventario y compras

Migraciones `2026_12_03_004832` … `2026_12_03_004906`, en orden de dependencias. Validadas con `migrate:fresh --seed`,
`rollback` total y `migrate` en MySQL 8.0.44 (`krea_lab_validacion`).

| Grupo               | Tablas                                                                                                                                                                                                                                                                                                               | Notas                                                                                                                        |
| ------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| Catálogos generales | `secuencias_folio`, `unidades_medida`, `impuestos`, `categorias_materiales`                                                                                                                                                                                                                                          | Folios con bloqueo de fila; unidades con `factor_base` por magnitud; impuestos sin tasas precargadas                         |
| Inventario          | `almacenes`, `articulos_inventario`, `materiales`, `existencias`, `movimientos_inventario`                                                                                                                                                                                                                           | `articulos_inventario` unifica materiales y variantes con stock: `UNIQUE(almacen_id, articulo_inventario_id)` en existencias |
| Catálogo comercial  | `categorias_productos` (autorreferencia), `colecciones`, `atributos`, `valores_atributo`, `productos`, `producto_coleccion`, `atributo_producto`, `variantes_producto`, `valor_atributo_variante`, `historial_precios_variante`, `multimedia_producto`, `opciones_personalizacion`, `valores_opcion_personalizacion` | Precio y SKU viven en la variante; todo producto tiene una variante predeterminada                                           |
| Compras             | `proveedores`, `contactos_proveedor`, `articulo_proveedor`, `ordenes_compra`, `lineas_orden_compra` (con `impuesto_id` y copia `tasa_impuesto`), `recepciones_compra`, `lineas_recepcion_compra`                                                                                                                     | La OC no es egreso; la recepción genera entradas de inventario idempotentes                                                  |
| Notificaciones      | `notifications`                                                                                                                                                                                                                                                                                                      | Tabla estándar de Laravel (canal `database`)                                                                                 |

### Valoración de inventario

- Costo promedio ponderado **global por artículo** (todos los almacenes), en `articulos_inventario.costo_promedio`.
- Unidades: `costo_unitario` y `costo_promedio` están en **centavos por unidad de medida** con 6 decimales
  (p. ej. filamento a $0.35/g = `35.000000`). Importes de movimientos: `costo_total_centavos` entero con signo,
  redondeo mitad hacia arriba.
- Solo recalculan el promedio: inventario inicial, entrada por compra y entrada de producción. Salidas, mermas,
  ajustes y transferencias se valoran al promedio vigente.
- Limitaciones documentadas: no hay costeo por lote ni PEPS; un ajuste positivo sin costo entra al promedio vigente;
  el promedio no distingue almacenes (adecuado para un solo negocio con costos homogéneos).

### Integridad de inventario

- `ServicioInventario` es el único escritor de `existencias`; bloquea la fila del artículo (`SELECT … FOR UPDATE`)
  y crea el movimiento en la misma transacción. Sin existencias negativas salvo `permite_negativo`.
- `movimientos_inventario` e `historial_precios_variante`: solo inserción (modelo + builder + triggers MySQL/SQLite).
- `clave_idempotencia` única: reintentos de recepciones (y en el futuro webhooks/pedidos) no duplican movimientos.
- Reservas (`existencias.cantidad_reservada`) se activarán con el carrito y los pedidos (Fase 4).

### Ampliación de Fase 2 (2026-12-22)

| Grupo                      | Tablas                                                                                                                                                                     | Notas                                                                                                                                                                                                                         |
| -------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Ubicaciones y lotes        | `ubicaciones_almacen`, `lotes_inventario`; `articulos_inventario.controla_lotes`; `existencias`/`movimientos_inventario` con `ubicacion_almacen_id` y `lote_inventario_id` | Unicidad `existencias_almacen_articulo_ubicacion_lote_unique` sobre columnas generadas `clave_ubicacion`/`clave_lote` = `coalesce(id, 0)` (los NULL no rompen la unicidad en MySQL). Costo promedio sigue global por artículo |
| Conteos físicos            | `conteos_fisicos`, `lineas_conteo_fisico`                                                                                                                                  | Teórico congelado al iniciar; cierre genera ajustes idempotentes `conteo_fisico:{id}:linea:{linea}`                                                                                                                           |
| Solicitudes y cotizaciones | `solicitudes_compra`, `lineas_solicitud_compra`, `cotizaciones_proveedor`, `lineas_cotizacion_proveedor`; `ordenes_compra.solicitud_compra_id`                             | Archivo de cotización en disco privado                                                                                                                                                                                        |
| Paquetes                   | `componentes_paquete`                                                                                                                                                      | Sin anidación; disponibilidad = mínimo de componentes                                                                                                                                                                         |
| Roles                      | `roles.activo`                                                                                                                                                             | Rol restringido deja de otorgar permisos                                                                                                                                                                                      |
| Notificaciones             | `preferencias_notificacion` (usuario, tipo, canal)                                                                                                                         | Tipos en `App\Support\Notificaciones\TiposNotificacion`                                                                                                                                                                       |

## Comercial y finanzas (`2026_12_10_*`)

`clientes`, `direcciones_cliente`, `cuentas_financieras`, `categorias_financieras`, `periodos_financieros`,
`eventos_periodo_financiero`, `pedidos`, `lineas_pedido`, `eventos_pedido`, `intentos_pago`, `eventos_pasarela`,
`ventas`, `lineas_venta`, `notas_credito`, `lineas_nota_credito`, `documentos_saldo`, `pagos`, `aplicaciones_pago`,
`movimientos_financieros`, `transferencias_internas`, `reembolsos`, `presupuestos`.

- CHECKs nativos en MySQL (emulados con triggers en SQLite) para importes, saldos y meses válidos.
- Inmutabilidad en tres capas (trait `RegistroFinanciero`, `ConsultaFinanciera`, triggers). Reversas como fila espejo
  (`revierte_a_id` único, folio `-R`) en el periodo abierto; nunca se borra.
- Morph map: `cliente`, `pedido`, `venta`, `nota_credito`, `pago`, `transferencia_interna`, `documento_saldo`.
- La venta nace en la entrega; cobros previos son anticipo (pasivo). Fórmulas únicas en `IndicadoresFinancieros`.
  Detalle y decisiones en `docs/FINANCIAL_RULES.md` §15.

## Personal (`2026_12_12_*`)

`departamentos`, `puestos`, `horarios_trabajo`, `empleados`, `contratos_empleado`, `documentos_empleado`,
`tipos_incidencia`, `incidencias_empleado`, `registros_asistencia`, `solicitudes_ausencia`, `compensaciones_empleado`,
`actividades_empleado`.

- CURP, RFC, NSS, fecha de nacimiento, domicilio y contacto de emergencia: columnas TEXT con cast `encrypted`.
- `empleados.usuario_id` único y opcional; la baja no borra ni desactiva la cuenta salvo elección explícita.
- Sueldos en centavos, solo inserción; un registro nuevo cierra el anterior. No es nómina.
- Asistencia en UTC con `fecha` en día comercial.

## Maquinaria y costeo (`2026_12_13_*`)

`tipos_maquina`, `maquinas`, `documentos_maquina`, `refacciones_maquina`, `registros_uso_maquina` (origen polimórfico),
`planes_mantenimiento`, `mantenimientos_maquina`, `alertas_mantenimiento`, `recetas`, `versiones_receta`,
`componentes_receta`, `operaciones_receta`, `tarifas_costeo` (`valor` DECIMAL(18,6) con vigencia).

- Recetas versionadas: una versión usada no se edita (`primer_uso_en`). Costo estándar con
  `CalculadoraCostoEstandar` (nunca calcula con ceros si falta un dato). Ver `docs/PRODUCTION.md` §10.
- Pendiente de enlazar: `maquinas.empleado_id` (hoy `usuario_id`), `mantenimientos_maquina.documento_saldo_id`.

## Contenido del sitio (`2026_12_14_*`)

`archivos_medios`, `paginas_contenido`, `secciones_contenido`, `lineas_negocio`, `escenas_proceso`,
`preguntas_frecuentes`, `banners`.

- Las secciones son el borrador; publicar guarda la instantánea `contenido_publicado` con huella sha256. El público
  solo lee la instantánea. Las páginas legales requieren aprobación ligada a esa huella.
- Medios: variantes WebP públicas, original en disco privado.

## Tienda en línea (`2026_12_20_*`)

`configuraciones_pasarela` (llaves y contraseña del webhook cifradas), `metodos_envio`, `zonas_envio`, `tarifas_envio`,
`envios`, `carritos`, `lineas_carrito`, `reservas_inventario`. Además: `movimientos_inventario.periodo_financiero_id`
(validado con `AsegurarPeriodoAbierto`), `pedidos.contacto`, `terminos_aceptados_en`, `huella_terminos`.

- Reservas: `ServicioInventario::reservar/confirmarReservas/extenderReservas/liberarReservas` actualizan
  `existencias.cantidad_reservada` con bloqueo; `krea:liberar-reservas` (cada minuto) y `krea:conciliar-pagos` (cada 15 min).
  `reservas_inventario.orden_produccion_id` (nullable, sin FK porque `ordenes_produccion` se crea después; solo la
  escribe el servicio): material apartado al liberar una OP (`reservarParaOrden`), consumido al iniciar.
- Salidas: venta, transferencia, consumo de producción y devolución a proveedor solo usan lo no reservado más las
  reservas de su dueño (`consumeReservasDe`). `registrarSalidaRepartida` reparte por ubicación y lote (FEFO, piezas
  `{clave}:p{n}`); `reintegrarEnOrigen` devuelve a la fila de salida. Disponibilidad en línea:
  `consultaDisponibleParaReserva` (almacén predeterminado, todas sus ubicaciones y lotes vigentes, menos reservado).
  Las filas en conteo físico abierto no admiten movimientos.
- `reembolsos.clave_idempotencia` (única): una solicitud de reembolso por clave.
- Pago confirmado solo tras consultar el cargo (order_id, monto, moneda); `eventos_pasarela` idempotente.

## Punto de venta y promociones (`2026_12_21_*`)

`cajas`, `sesiones_caja` (una abierta por caja y por usuario con columnas únicas nulables), `movimientos_caja`,
`ventas_sesion_caja`, `pagos_sesion_caja`, `promociones`, `reglas_promocion`, `cupones`, `usos_cupon`,
`aplicaciones_promocion`. Faltante de caja = gasto operativo; sobrante = cobro neutral; entradas y salidas de efectivo
como transferencias internas.

## Producción (`2026_12_22_*`)

`ordenes_produccion`, `eventos_orden_produccion`, `consumos_orden_produccion`, `tiempos_orden_produccion`; además
`maquinas.empleado_id` y `mantenimientos_maquina.documento_saldo_id`. La recepción de compra genera su CxP en la misma
transacción. Capitalizable: materiales, insumos y empaque; depreciación por horas de uso. Ver `docs/PRODUCTION.md` §11.

## Posventa y cotizaciones (`2026_12_23_*`)

`politicas_posventa`, `politicas_garantia_producto`, `devoluciones`, `lineas_devolucion`, `garantias` (una por línea
de venta, fijada al reconocer la venta), `reclamaciones_garantia`, `cotizaciones` (versionadas; enlace firmado),
`lineas_cotizacion`, `evidencias_posventa` (disco privado), `eventos_posventa`.

## Convenciones de esquema para los siguientes módulos

- PK `id` BIGINT; FK `<entidad>_id` con `constrained()`; regla de borrado explícita (`restrictOnDelete` por
  defecto en datos comerciales/financieros; `cascadeOnDelete` solo en dependientes puros como líneas de un borrador).
- Identificadores de MySQL ≤ 64 caracteres: nombrar explícitamente índices compuestos largos.
- Dinero `BIGINT` `*_centavos` (con signo solo cuando el concepto lo requiera). Tarifas `DECIMAL(18,6)`. Cantidades `DECIMAL(14,4)`.
- Estados como `string` respaldado por Enum PHP (no ENUM de MySQL) para poder ampliarlos sin migrar tipos.
- Históricos: los documentos comerciales copian (snapshot) nombre, SKU, precio, impuestos y costo al momento de la operación.
- `softDeletes` solo en catálogos; documentos comerciales y financieros se cancelan, no se borran.
- JSON únicamente para configuraciones dinámicas o metadatos (p. ej. respuestas de personalización ya validadas).

Esquemas propuestos para finanzas y producción: `docs/FINANCIAL_RULES.md` y `docs/PRODUCTION.md`.

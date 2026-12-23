# Arquitectura de KREA LAB

Monolito modular Laravel 13 + Inertia v3 + Vue 3 (TypeScript) + Tailwind 4 + MySQL 8 (motor oficial).
Sin microservicios. El backend es la única fuente de verdad para precios, existencias,
permisos y operaciones financieras.

## Versiones verificadas (2026-12-02)

| Componente                                  | Versión                                                 |
| ------------------------------------------- | ------------------------------------------------------- |
| PHP                                         | 8.4.24                                                  |
| laravel/framework                           | 13.45                                                   |
| inertiajs/inertia-laravel / @inertiajs/vue3 | 3.x                                                     |
| laravel/fortify                             | 1.37+ (registro, 2FA, passkeys, verificación de correo) |
| spatie/laravel-permission                   | 8.5.2                                                   |
| pestphp/pest                                | 5.x                                                     |
| tailwindcss                                 | 4.x                                                     |
| Vite                                        | vite-plus 1.8 (`vp build`, `vp check`)                  |
| Base de datos local                         | MySQL 8.0.44 (servidor local en 127.0.0.1:8889)         |

## Áreas

| Área               | Prefijo URL | Prefijo de nombre de ruta | Layout Vue                  | Acceso                                                             |
| ------------------ | ----------- | ------------------------- | --------------------------- | ------------------------------------------------------------------ |
| Tienda pública     | `/`         | `tienda.*`                | `layouts/StoreLayout.vue`   | Público                                                            |
| Portal del cliente | `/cuenta`   | `cuenta.*`                | `layouts/AccountLayout.vue` | `auth`, `verified`                                                 |
| ERP administrativo | `/admin`    | `admin.*`                 | `layouts/AdminLayout.vue`   | `auth`, `verified`, `erp` (permiso `erp.acceder` + 2FA confirmada) |

Las rutas viven en `routes/web.php` (tienda), `routes/cuenta.php` y `routes/admin.php`.
Los controladores se agrupan por área: `App\Http\Controllers\Admin\…`, `…\Cuenta\…`, `…\Tienda\…`.
Las páginas Vue siguen la misma división: `resources/js/pages/admin/…`, `pages/cuenta/…`, `pages/tienda/…`.

## Organización del backend

- `app/Enums` — estados y catálogos fijos del sistema (claves TitleCase, valores snake_case en español).
- `app/Models` — modelos Eloquent. Las tablas en español declaran `protected $table` explícito.
- `app/Actions/<Modulo>` — operaciones de negocio con una sola responsabilidad (p. ej. `CrearUsuarioAdministrativo`).
- `app/Services/<Modulo>` — servicios con estado o integración externa (p. ej. `Auditoria\RegistradorAuditoria`, `Pagos\Openpay\…`).
- `app/Policies` — autorización por recurso. Ocultar un botón en Vue **no** es seguridad.
- `app/Http/Requests/<Area>/…` — validación con Form Requests.
- `app/Support/Permisos/CatalogoPermisos.php` — catálogo controlado de permisos (ver `docs/PERMISSIONS.md`).

## Contrato de props compartidas de Inertia

`HandleInertiaRequests::share()` expone:

```ts
type SharedProps = {
    name: string;
    auth: {
        user: User | null;
        permisos: string[]; // nombres de permisos efectivos (vía roles + directos)
        roles: string[]; // nombres de roles
        accesoErp: boolean; // puede entrar a /admin
    };
    sidebarOpen: boolean;
};
```

El frontend usa `auth.permisos` solamente para mostrar/ocultar navegación y acciones.
Toda acción se vuelve a autorizar en el servidor.

## Dinero y cantidades

- Importes transaccionales (precios, totales, pagos, movimientos): **enteros en centavos MXN**
  (`BIGINT`), columnas con sufijo `_centavos`. Nunca `float`.
- Tarifas unitarias que requieren más precisión (costo por gramo, kWh, etc.): `DECIMAL(18,6)`,
  operadas con `BCMath\Number` (PHP 8.4).
- Cantidades físicas (gramos, metros, piezas): `DECIMAL(14,4)`.
- La conversión a texto (`$1,234.50 MXN`) se hace en un único formateador por capa.

## Fechas

- `APP_TIMEZONE=UTC`: todo se almacena en UTC.
- Zona comercial `America/Mexico_City` configurable; se usa para presentar fechas y
  para delimitar periodos de reportes (día comercial).

## Auditoría y correlación

Cada solicitud recibe un `X-Correlation-Id` (middleware `AsignarIdentificadorCorrelacion`).
`RegistradorAuditoria` escribe en `registros_auditoria`, que es inmutable a nivel de modelo.
Ver `docs/SECURITY.md`.

## Agentes

Ver `docs/IMPLEMENTATION_STATUS.md` para la bitácora real de agentes utilizados y propiedad de archivos.

## Contratos entre módulos y propiedad de archivos (bloque 4, 2026-12-22)

Definido por el agente líder antes de delegar. Ningún agente crea una tabla equivalente a una ya asignada a otro.

### Archivos por módulo (cada módulo es dueño del suyo)

| Recurso            | Ubicación                                                                                   |
| ------------------ | ------------------------------------------------------------------------------------------- |
| Permisos           | `app/Support/Permisos/Modulos/<Modulo>.php` (agregados por `CatalogoPermisos`)              |
| Rutas del ERP      | `routes/admin/<modulo>.php` (cargadas por `routes/admin.php`)                               |
| Navegación del ERP | `resources/js/lib/navegacion/<grupo>.ts` (ensamblada por `lib/navegacionAdmin.ts`)          |
| Tipos TypeScript   | `resources/js/types/<modulo>.ts`                                                            |
| Seeders            | `database/seeders/<Modulo>Seeder.php`, llamado desde `DatabaseSeeder` (solo datos técnicos) |
| Pruebas            | `tests/Feature/<Modulo>/…`                                                                  |

Archivos compartidos que solo modifica el líder: `CLAUDE.md`, `docs/IMPLEMENTATION_STATUS.md`, `docs/DATABASE.md`,
`docs/PERMISSIONS.md`, `docs/DECISIONS.md`, `docs/ROADMAP.md`, este documento, `routes/admin.php`,
`lib/navegacionAdmin.ts`, `CatalogoPermisos.php`.

### Rangos de marca de tiempo de migraciones

| Rango            | Dueño                                                                                   |
| ---------------- | --------------------------------------------------------------------------------------- |
| `2026_12_03_*`   | Fases 1–2 (edición de las originales + tablas nuevas de inventario/compras/catálogo)    |
| `2026_12_04_*`   | Pendientes de fases 1–2 que dependan de tablas posteriores                              |
| `2026_12_10_*`   | Núcleo comercial y financiero                                                           |
| `2026_12_12_*`   | Personal                                                                                |
| `2026_12_13_*`   | Maquinaria, mantenimiento, recetas y tarifas de costeo                                  |
| `2026_12_14_*`   | Contenido (CMS) y tienda pública                                                        |
| `2026_12_20_*` → | Bloques posteriores (carrito, Openpay, POS, envíos, producción, cotizaciones, reportes) |

### Entidades y su dueño (nombres vinculantes)

| Entidad                                                                                                                                                                                                                                                                          | Dueño               |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------- |
| `ubicaciones_almacen`, `lotes_inventario`, `conteos_fisicos`, `lineas_conteo_fisico`, `solicitudes_compra`, `lineas_solicitud_compra`, `cotizaciones_proveedor`, `lineas_cotizacion_proveedor`, `componentes_paquete`, `preferencias_notificacion`; `roles.activo`               | Fases 1–2           |
| `clientes`, `direcciones_cliente`, `pedidos`, `lineas_pedido`, `eventos_pedido`, `ventas`, `lineas_venta`, `notas_credito`, `lineas_nota_credito`                                                                                                                                | Núcleo comercial    |
| `cuentas_financieras`, `categorias_financieras`, `periodos_financieros`, `eventos_periodo_financiero`, `documentos_saldo`, `pagos`, `aplicaciones_pago`, `movimientos_financieros`, `transferencias_internas`, `reembolsos`, `presupuestos`, `intentos_pago`, `eventos_pasarela` | Núcleo financiero   |
| `departamentos`, `puestos`, `empleados`, `horarios_trabajo`, `contratos_empleado`, `documentos_empleado`, `tipos_incidencia`, `incidencias_empleado`, `registros_asistencia`, `solicitudes_ausencia`, `compensaciones_empleado`, `actividades_empleado`                          | Personal            |
| `tipos_maquina`, `maquinas`, `documentos_maquina`, `registros_uso_maquina`, `planes_mantenimiento`, `mantenimientos_maquina`, `alertas_mantenimiento`, `refacciones_maquina`, `recetas`, `versiones_receta`, `componentes_receta`, `operaciones_receta`, `tarifas_costeo`        | Maquinaria y costeo |
| `paginas_contenido`, `secciones_contenido`, `lineas_negocio`, `escenas_proceso`, `preguntas_frecuentes`, `banners`, `archivos_medios`, `redirecciones` (si se justifican)                                                                                                        | Contenido           |
| `carritos`, `lineas_carrito`, `reservas_inventario`, `promociones`, `cupones`, `metodos_envio`, `zonas_envio`, `tarifas_envio`, `envios`, `sesiones_caja`, `ordenes_produccion` y dependientes, `cotizaciones` y dependientes, `devoluciones`, `garantias`                       | Bloques posteriores |

### Contratos de servicio

- `App\Services\Inventario\ServicioInventario::registrar()` y `transferir()` conservan su firma; parámetros nuevos
  (ubicación, lote) solo como opcionales con valor por omisión. Es el único escritor de `existencias`.
- `App\Services\Auditoria\RegistradorAuditoria` y `Auditable` para todo evento relevante.
- `App\Services\Folios\GeneradorFolios` para todo folio nuevo (pedidos, ventas, pagos, OP, cotizaciones…).
- `App\Services\Finanzas\IndicadoresFinancieros`: única fuente de fórmulas del dashboard y los reportes.
- `App\Actions\Finanzas\AsegurarPeriodoAbierto`: la llaman todas las operaciones financieras y de inventario.
- Componentes compartidos de `resources/js/components/admin` y `components/ui`: su API (props, slots, eventos)
  es estable; los cambios visuales no rompen a quien los usa.

## Ola 2 — propiedad de archivos (2026-12-22)

| Agente                                                                            | Migraciones                                                                                                                                                                                                                                    | Permisos (`Modulos/`)                                                            | Rutas                                                                                                       | Navegación                    | Archivos compartidos que puede editar                                                                                                                                                                                            |
| --------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- | ----------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Tienda en línea (carrito, reservas, checkout, Openpay, envíos, portal de compras) | nuevas `2026_12_20_*`; edita las `2026_12_10_*` de `pedidos`, `lineas_pedido`, `intentos_pago`, `eventos_pasarela`, `direcciones_cliente`; edita `2026_12_03_*` de `existencias`/`movimientos_inventario` (reservas y `periodo_financiero_id`) | `TiendaEnLinea.php` (`tienda.*`)                                                 | `routes/tienda.php` (carrito/checkout/webhook), `routes/admin/tienda.php`, `routes/cuenta/compras.php`      | `navegacion/tiendaEnLinea.ts` | `ServicioInventario` (único agente que lo edita en esta ola; firmas existentes intactas), `StoreLayout` (solo props de carrito), `pages/cuenta/Inicio.vue`, `config/pagos.php`, `bootstrap/app.php` (excepción CSRF del webhook) |
| Punto de venta y promociones                                                      | nuevas `2026_12_21_*`                                                                                                                                                                                                                          | `PuntoVenta.php` (`punto_venta.*`)                                               | `routes/admin/punto-venta.php`                                                                              | `navegacion/puntoVenta.ts`    | ninguno; liga ventas/pagos con tablas propias (no edita `2026_12_10_*`)                                                                                                                                                          |
| Producción e integración financiera                                               | nuevas `2026_12_22_*`; edita `2026_12_13_*` de `maquinas` (`empleado_id`) y `mantenimientos_maquina` (`documento_saldo_id`)                                                                                                                    | `Produccion.php`, `Maquinaria.php`                                               | `routes/admin/produccion.php`, `routes/admin/maquinaria.php`                                                | `navegacion/produccion.ts`    | `RegistrarRecepcionCompra` (generar CxP con `RegistrarDocumentoCompra`), `IndicadoresFinancieros` (depreciación), pruebas de escenarios pendientes                                                                               |
| Posventa y cotizaciones a clientes                                                | nuevas `2026_12_23_*`                                                                                                                                                                                                                          | `Posventa.php` (`posventa.*`), `Comercial.php` (solo `comercial.cotizaciones.*`) | `routes/admin/posventa.php`, `routes/admin/comercial.php` (solo cotizaciones), `routes/cuenta/posventa.php` | `navegacion/posventa.ts`      | ninguno fuera de su módulo; devoluciones usan `CrearNotaCredito` y `ServicioInventario::registrar` sin modificarlos                                                                                                              |

Reglas: `DatabaseSeeder` y `CatalogosTecnicosSeeder` admiten una línea por agente (el líder resuelve conflictos);
nadie edita layouts del ERP, `components/admin|ui|marca`, `app.css`, seguridad ni documentos compartidos.

## Ola 3 — propiedad de archivos (2026-12-22)

| Agente                              | Propiedad                                                                                                                                                                                                                                                                                                                                       |
| ----------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Reportes, tablero y exportaciones   | `Modulos/Reportes.php`, `routes/admin/reportes.php`, `navegacion/reportes.ts`, `app/Services/Reportes/**`, `app/Support/Exportacion/**`, `pages/admin/reportes/**`, `pages/admin/Panel.vue` y `PanelController` (tablero de inicio); consume `IndicadoresFinancieros` y servicios de los módulos sin modificarlos (reporta si falta una fuente) |
| Integración comercial               | carrito y checkout (`app/Actions/Tienda/**`, `pages/tienda/carrito                                                                                                                                                                                                                                                                              | checkout/**`), promociones en línea (`MotorPromociones`, `CargadorPromociones`, tablas de promociones si requieren ligar pedidos), `ReconocerVenta`(paquetes),`RegistrarReembolso`y migración de`reembolsos` (`intento_pago_id`), migración de `variantes_producto` (`codigo_barras`) y su uso en POS y catálogo, promociones por categoría con descendientes |
| Experiencia pública y accesibilidad | `layouts/StoreLayout.vue`, `components/publico                                                                                                                                                                                                                                                                                                  | marca                                                                                                                                                                                                                                                                                                                                                         | tienda/**`, `pages/tienda/**`salvo carrito y checkout,`tests/Browser/**`(salvo`CompraEnLineaTest`), `CapturasTest`, SSR en ejecución |
| Seguridad, auditoría y operación    | `app/Http/Middleware/**` (CSP, cabeceras), `RegistradorAuditoria`, `AuditoriaController`, `config/**` de seguridad, `docs/SECURITY.md`, `docs/DEPLOYMENT.md`, pruebas en `tests/Feature/Seguridad/**`                                                                                                                                           |

Los documentos compartidos (`IMPLEMENTATION_STATUS`, `DATABASE`, `PERMISSIONS`, `DECISIONS`, `ROADMAP`) siguen siendo del líder.

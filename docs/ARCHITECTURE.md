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

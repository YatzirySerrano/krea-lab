# Base de datos

Motor local: MariaDB 11.4 (driver `mysql`). Producción objetivo: MySQL 8 / MariaDB 10.6+, `utf8mb4`, zona UTC.
Pruebas automatizadas: SQLite en memoria (`phpunit.xml`). Validación de migraciones contra MariaDB real:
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

## Convenciones de esquema para los siguientes módulos

- PK `id` BIGINT; FK `<entidad>_id` con `constrained()`; regla de borrado explícita (`restrictOnDelete` por
  defecto en datos comerciales/financieros; `cascadeOnDelete` solo en dependientes puros como líneas de un borrador).
- Dinero `BIGINT` `*_centavos` (con signo solo cuando el concepto lo requiera). Tarifas `DECIMAL(18,6)`. Cantidades `DECIMAL(14,4)`.
- Estados como `string` respaldado por Enum PHP (no ENUM de MySQL) para poder ampliarlos sin migrar tipos.
- Históricos: los documentos comerciales copian (snapshot) nombre, SKU, precio, impuestos y costo al momento de la operación.
- `softDeletes` solo en catálogos; documentos comerciales y financieros se cancelan, no se borran.
- JSON únicamente para configuraciones dinámicas o metadatos (p. ej. respuestas de personalización ya validadas).

Esquemas propuestos para finanzas y producción: `docs/FINANCIAL_RULES.md` y `docs/PRODUCTION.md`.

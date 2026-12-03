# Pruebas

## Comandos

| Verificación                          | Comando                                                                    |
| ------------------------------------- | -------------------------------------------------------------------------- |
| Pruebas (SQLite en memoria, aisladas) | `php artisan test --compact`                                               |
| Formato PHP                           | `vendor/bin/pint --dirty --format agent`                                   |
| Análisis estático (Larastan)          | `vendor/bin/phpstan analyse --memory-limit=1G`                             |
| Tipos TypeScript                      | `npm run types:check`                                                      |
| Lint y formato frontend               | `npx vp check` (`npm run check:fix` para corregir)                         |
| Compilación                           | `npm run build`                                                            |
| Migraciones en MariaDB real           | `DB_DATABASE=krea_lab_validacion php artisan migrate:fresh --seed --force` |

La base aislada `krea_lab_validacion` existe solo para validar migraciones; **nunca** ejecutar comandos destructivos
contra `krea_lab`.

## Convenciones

- `tests/TestCase.php` siembra `PermisosYRolesSeeder` en cada prueba con base de datos y desactiva Vite.
- Fábrica de usuarios: `User::factory()->conRol('ventas')` (incluye 2FA confirmada) y `->inactivo()`.
- Pruebas de funcionalidad (HTTP) primero; unitarias solo para lógica pura.
- No se envían correos reales: `MAIL_MAILER=array` y `Notification::fake()`.

## Cobertura actual (Fase 1)

`tests/Feature/Admin`: acceso al ERP (invitado, cliente, sin 2FA, inactivo, redirección del dashboard,
registro solo clientes, props compartidas), usuarios (alta con enlace, superadmin protegido, roles desconocidos,
auditoría de roles, desactivación con motivo, auto-desactivación, filtros), roles (catálogo controlado, roles de
sistema, eliminación con usuarios, auditoría de permisos, revocación inmediata, duplicado, solo lectura),
auditoría (permiso, saneamiento, inmutabilidad, login/fallo, correlación, filtros) y catálogo (sincronización idempotente).

## Pendiente

- Pruebas de navegador: el proyecto no instala `pestphp/pest-plugin-browser`; requiere aprobación del propietario.
- Revisión visual responsive (390×844, 768×1024, 1440×900, 1920×1080) por una persona: el entorno de los agentes
  no interpreta imágenes.

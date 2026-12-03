# Seguridad

## Implementado (Fase 1)

| Control                | Implementación                                                                                                                                          |
| ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Autenticación          | Fortify: login con throttling (5/min por correo+IP), verificación de correo, restablecimiento, 2FA TOTP con confirmación, passkeys                      |
| 2FA obligatoria en ERP | Middleware `erp` (`App\Http\Middleware\AccesoErp`) redirige a Seguridad si no hay 2FA confirmada                                                        |
| Cuentas desactivadas   | `AsegurarUsuarioActivo` cierra la sesión (cubre passkeys y "recordarme"); al desactivar se borran sesiones de BD; `Gate::before` niega todo a inactivos |
| Autorización           | Policies (`UsuarioPolicy`, `RolPolicy`, `RegistroAuditoriaPolicy`) + permisos del catálogo; Form Requests con `authorize()`                             |
| Registro público       | Solo crea clientes (rol Cliente)                                                                                                                        |
| Mass assignment        | `activo`, `email_verified_at`, roles y contraseñas nunca se asignan desde `fillable`; se usan acciones explícitas                                       |
| Altas administrativas  | Contraseña aleatoria de 40 caracteres + enlace de restablecimiento; nadie conoce la contraseña del nuevo usuario                                        |
| CSRF / XSS             | Middleware `web` de Laravel; Vue escapa por defecto (prohibido `v-html` con contenido de usuario sin sanitizar)                                         |
| SQL injection          | Eloquent/Query Builder con parámetros enlazados                                                                                                         |
| Correlación            | `X-Correlation-Id` por solicitud (Context de Laravel, se propaga a colas)                                                                               |

## Prevención de escalación de privilegios

`App\Actions\Seguridad\PrevenirEscalacionPrivilegios` (probado en `EscalacionPrivilegiosTest`):

- Fuera del superadministrador, nadie otorga a un rol o a una persona permisos que no posee (crear, editar o
  duplicar roles; asignar roles cuyo conjunto de permisos excede los del actor).
- Nadie salvo un superadministrador modifica sus propios roles. Retirar privilegios siempre es posible con el permiso de la acción.
- Acciones de usuario independientes: datos (`…editar`), roles (`…asignar_roles`), estado (`…activar`) y
  sesiones (`…cerrar_sesiones`), cada una con ruta, policy y prueba propias.
- Cuentas desactivadas: `User::hasPermissionTo()` devuelve falso. Esto es necesario porque el `Gate::before` de
  Spatie se ejecuta antes que el de la aplicación; sin esta regla, un usuario inactivo conservaba permisos fuera de HTTP.
- `Gate::before` de la aplicación solo concede al superadministrador nombres del catálogo; las habilidades de policy
  (bitácora inmutable, roles de sistema, no auto-desactivarse) se evalúan siempre.
- Cerrar sesiones elimina las filas de `sessions` y rota `remember_token` (invalida "recordarme").

## Auditoría

`App\Services\Auditoria\RegistradorAuditoria` es el único escritor de `registros_auditoria`.

- Registra: usuario y nombre, acción, módulo, entidad, valores anteriores/nuevos, contexto, motivo, IP, agente,
  correlación y origen (`web`, `consola`; `cola`/`webhook` se fijarán con `Context::add('origen_auditoria', …)`).
- Sanea claves que contengan: password, contrasena, token, secret, llave_privada, private_key, two_factor,
  recovery_code, cvv, cvc, numero_tarjeta, card_number, api_key → `[OCULTO]`.
- Eventos actuales: inicio/cierre de sesión, intentos fallidos (solo el correo), bloqueo por intentos, registro,
  restablecimiento de contraseña, cambios de 2FA, alta/edición de usuarios (trait `Auditable`), cambios de roles
  de usuario, activación/desactivación con motivo, alta/edición/duplicado/eliminación de roles con permisos
  otorgados y revocados.
- **Inmutabilidad, alcance real:**
    1. Eventos del modelo (`updating`/`deleting` lanzan excepción).
    2. Builder `ConsultaAuditoria`: rechaza `update`, `delete`, `upsert`, `increment`, `truncate` masivos.
    3. Triggers `BEFORE UPDATE/DELETE` en MySQL (y SQLite en pruebas): bloquean también `DB::table()` y SQL directo
       ejecutado con el usuario de la aplicación.
    4. Sin llave foránea en `usuario_id`: eliminar una cuenta no modifica la bitácora.
       Fuera de alcance: un usuario de base de datos con privilegio `TRIGGER`/`DROP` puede eliminar los triggers. En
       producción, la aplicación debe conectarse con un usuario sin esos privilegios (ver `DEPLOYMENT.md`).
- Retención: configurable en `/admin/configuracion/auditoria` (permiso `seguridad.auditoria.configurar_retencion`,
  mínimo 24 meses, vacío = indefinido). **No existe depuración automática**; una futura depuración exigirá exportar
  y resguardar la evidencia, y retirar los triggers mediante una migración explícita y auditada.

## Pendiente

- Rate limiting dedicado para acciones sensibles del ERP y para webhooks.
- Cifrado de credenciales de integraciones (Openpay) en `configuraciones` con `es_cifrado` — diseño en `docs/OPENPAY.md`.
- Almacenamiento privado y descargas firmadas para archivos de clientes.
- Encabezados de seguridad (CSP compatible con openpay.js, HSTS) — ver `docs/DEPLOYMENT.md`.
- Exportaciones auditadas de la bitácora.

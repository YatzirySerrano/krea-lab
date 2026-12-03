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
- Inmutable: el modelo impide `update`/`delete`; no existen rutas ni permisos para modificarla.
- Retención (pendiente de decisión del propietario): proponer 5 años para eventos financieros y 1 año para
  autenticación, con depuración mediante comando programado que conserve evidencia exportada.

## Pendiente

- Rate limiting dedicado para acciones sensibles del ERP y para webhooks.
- Cifrado de credenciales de integraciones (Openpay) en `configuraciones` con `es_cifrado` — diseño en `docs/OPENPAY.md`.
- Almacenamiento privado y descargas firmadas para archivos de clientes.
- Encabezados de seguridad (CSP compatible con openpay.js, HSTS) — ver `docs/DEPLOYMENT.md`.
- Gestión de sesiones activas por usuario desde el ERP.
- Exportaciones auditadas de la bitácora.

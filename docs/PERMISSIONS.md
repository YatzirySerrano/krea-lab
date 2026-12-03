# Roles y permisos

Implementado con Spatie Laravel Permission 8.5 (modelos propios `App\Models\Rol` y `App\Models\Permiso`).

## Principios

1. **Catálogo controlado** (`app/Support/Permisos/CatalogoPermisos.php`). Un permiso existe solo si respalda una
   capacidad implementada. La interfaz asigna/revoca permisos del catálogo; no puede inventar nombres.
2. Nomenclatura `modulo.recurso.accion` (`seguridad.usuarios.crear`). Acciones previstas: consultar, crear, editar,
   eliminar, archivar, aprobar, cancelar, autorizar_descuentos, exportar, importar, consultar_costos,
   consultar_finanzas, gestionar_credenciales, reembolsar, configurar.
3. Al agregar un módulo: declarar sus permisos en el catálogo, ejecutar `php artisan krea:sincronizar-permisos`
   (idempotente; no altera los permisos que el propietario ajustó en roles existentes) y proteger rutas con policies.
4. El superadministrador obtiene todos los permisos del catálogo vía `Gate::before`, pero las reglas de las policies
   (roles de sistema inmutables, bitácora inmutable, no auto-desactivarse) se evalúan para todos.

## Permisos vigentes

| Permiso                            | Descripción                       | Sensible |
| ---------------------------------- | --------------------------------- | -------- |
| `erp.acceder`                      | Ingresar al ERP                   |          |
| `seguridad.usuarios.consultar`     | Consultar usuarios                |          |
| `seguridad.usuarios.crear`         | Crear usuarios administrativos    |          |
| `seguridad.usuarios.editar`        | Editar datos de usuarios          |          |
| `seguridad.usuarios.activar`       | Activar o desactivar usuarios     | Sí       |
| `seguridad.usuarios.asignar_roles` | Asignar y revocar roles           | Sí       |
| `seguridad.roles.consultar`        | Consultar roles y permisos        |          |
| `seguridad.roles.crear`            | Crear y duplicar roles            | Sí       |
| `seguridad.roles.editar`           | Editar roles y asignar permisos   | Sí       |
| `seguridad.roles.eliminar`         | Eliminar roles sin usuarios       | Sí       |
| `seguridad.auditoria.consultar`    | Consultar la bitácora             | Sí       |
| `configuracion.empresa.consultar`  | Consultar los datos de la empresa |          |
| `configuracion.empresa.editar`     | Editar los datos de la empresa    | Sí       |

## Roles iniciales

| Rol                                                                                      | Sistema        | Permisos iniciales                                                        |
| ---------------------------------------------------------------------------------------- | -------------- | ------------------------------------------------------------------------- |
| Superadministrador                                                                       | Sí (protegido) | Todo el catálogo, siempre                                                 |
| Administrador                                                                            | No             | Todo el catálogo al crearse (editable)                                    |
| Ventas, Finanzas, Compras, Inventario, Producción, Atención al cliente, Recursos humanos | No             | `erp.acceder` (se ampliarán con cada módulo)                              |
| Auditor                                                                                  | No             | `erp.acceder`, consultar usuarios, roles, auditoría y datos de la empresa |
| Cliente                                                                                  | Sí             | Ninguno (sin acceso al ERP)                                               |

## Reglas de protección (probadas en `tests/Feature/Admin`)

- Solo un superadministrador otorga o retira el rol de superadministrador y gestiona cuentas de superadministrador.
- No es posible retirar el rol ni desactivar al último superadministrador activo.
- Nadie puede desactivarse a sí mismo. La desactivación exige motivo, se audita y cierra sesiones.
- Roles de sistema: solo lectura. Roles con usuarios: no se eliminan.
- El registro público asigna exclusivamente el rol Cliente.
- Acceso al ERP: usuario activo + `erp.acceder` + 2FA confirmada (`KREA_EXIGIR_2FA_ERP`, verdadero por defecto).

## Primer superadministrador

```bash
php artisan migrate --seed            # catálogo y roles; no crea usuarios
php artisan krea:crear-superadministrador   # interactivo; contraseña ≥12 con mayúsculas, números y símbolos
```

Después debe iniciar sesión y activar 2FA en Configuración → Seguridad para entrar al ERP.

Pendiente: "activar/restringir" roles completos (requiere filtrar roles inactivos en la resolución de permisos).

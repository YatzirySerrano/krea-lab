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

| Permiso                                    | Descripción                                                             | Sensible |
| ------------------------------------------ | ----------------------------------------------------------------------- | -------- |
| `erp.acceder`                              | Ingresar al ERP administrativo                                          |          |
| `seguridad.usuarios.consultar`             | Consultar usuarios                                                      |          |
| `seguridad.usuarios.crear`                 | Crear usuarios administrativos                                          |          |
| `seguridad.usuarios.editar`                | Editar datos de usuarios                                                |          |
| `seguridad.usuarios.activar`               | Activar o desactivar usuarios                                           | Sí       |
| `seguridad.usuarios.asignar_roles`         | Asignar y revocar roles de usuarios                                     | Sí       |
| `seguridad.usuarios.cerrar_sesiones`       | Cerrar las sesiones activas de un usuario                               | Sí       |
| `seguridad.roles.consultar`                | Consultar roles y sus permisos                                          |          |
| `seguridad.roles.crear`                    | Crear y duplicar roles                                                  | Sí       |
| `seguridad.roles.editar`                   | Editar roles y asignar permisos                                         | Sí       |
| `seguridad.roles.eliminar`                 | Eliminar roles sin usuarios                                             | Sí       |
| `seguridad.auditoria.consultar`            | Consultar la bitácora de auditoría                                      | Sí       |
| `seguridad.auditoria.configurar_retencion` | Configurar la política de retención de auditoría                        | Sí       |
| `configuracion.empresa.consultar`          | Consultar los datos de la empresa                                       |          |
| `configuracion.empresa.editar`             | Editar los datos de la empresa                                          | Sí       |
| `configuracion.catalogos.gestionar`        | Gestionar unidades de medida, impuestos y categorías de materiales      |          |
| `configuracion.folios.gestionar`           | Gestionar series de folios                                              | Sí       |
| `catalogo.productos.consultar`             | Consultar productos                                                     |          |
| `catalogo.productos.crear`                 | Crear y duplicar productos                                              |          |
| `catalogo.productos.editar`                | Editar productos, variantes, multimedia y personalización               |          |
| `catalogo.productos.publicar`              | Publicar, despublicar y archivar productos                              |          |
| `catalogo.productos.editar_precios`        | Modificar precios de venta                                              | Sí       |
| `catalogo.productos.consultar_costos`      | Ver y editar costos estimados de productos                              | Sí       |
| `catalogo.categorias.gestionar`            | Gestionar categorías y subcategorías                                    |          |
| `catalogo.colecciones.gestionar`           | Gestionar colecciones                                                   |          |
| `catalogo.atributos.gestionar`             | Gestionar atributos y sus valores                                       |          |
| `inventario.materiales.consultar`          | Consultar materiales e insumos                                          |          |
| `inventario.materiales.gestionar`          | Crear y editar materiales e insumos                                     |          |
| `inventario.almacenes.gestionar`           | Gestionar almacenes                                                     |          |
| `inventario.existencias.consultar`         | Consultar existencias y movimientos; recibir alertas de inventario bajo |          |
| `inventario.costos.consultar`              | Ver costos y valoración de inventario                                   | Sí       |
| `inventario.movimientos.ajustar`           | Registrar ajustes, mermas e inventario inicial                          | Sí       |
| `inventario.movimientos.transferir`        | Transferir existencias entre almacenes                                  |          |
| `compras.proveedores.consultar`            | Consultar proveedores                                                   |          |
| `compras.proveedores.gestionar`            | Crear y editar proveedores                                              |          |
| `compras.ordenes.consultar`                | Consultar órdenes de compra                                             |          |
| `compras.ordenes.gestionar`                | Crear, editar y enviar órdenes de compra                                |          |
| `compras.ordenes.cancelar`                 | Cancelar órdenes de compra                                              | Sí       |
| `compras.recepciones.registrar`            | Registrar recepciones de mercancía                                      |          |

## Roles iniciales

| Rol                                                                                      | Sistema        | Permisos iniciales                                                        |
| ---------------------------------------------------------------------------------------- | -------------- | ------------------------------------------------------------------------- |
| Superadministrador                                                                       | Sí (protegido) | Todo el catálogo, siempre                                                 |
| Administrador                                                                            | No             | Todo el catálogo al crearse (editable)                                    |
| Ventas, Finanzas, Compras, Inventario, Producción, Atención al cliente, Recursos humanos | No             | `erp.acceder` (se ampliarán con cada módulo)                              |
| Auditor                                                                                  | No             | `erp.acceder`, consultar usuarios, roles, auditoría y datos de la empresa |
| Cliente                                                                                  | Sí             | Ninguno (sin acceso al ERP)                                               |

## Reglas de protección (probadas en `tests/Feature/Admin`)

- Nadie otorga permisos o roles que excedan los suyos; nadie (salvo superadministrador) cambia sus propios roles.
- Datos, roles, estado y sesiones de un usuario son acciones independientes con permisos propios.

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

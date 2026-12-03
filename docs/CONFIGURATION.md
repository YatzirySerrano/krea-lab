# Configuración

## Tres niveles

| Nivel                   | Dónde                                                          | Ejemplos                                                                                        | Quién                                        |
| ----------------------- | -------------------------------------------------------------- | ----------------------------------------------------------------------------------------------- | -------------------------------------------- |
| Infraestructura         | `.env` + `config/*.php` (`config/krea.php`)                    | BD, correo SMTP, colas, `KREA_EXIGIR_2FA_ERP`, zona comercial                                   | Despliegue. Nunca editable desde la interfaz |
| Negocio global          | Tabla `configuraciones` (escalares tipados) y tablas dedicadas | Nombre comercial, razón social, folios, vigencia de cotizaciones, credenciales Openpay cifradas | ERP, con permiso y auditoría                 |
| Preferencias personales | Cookies/usuario                                                | Tema claro/oscuro, estado del sidebar                                                           | Cada usuario                                 |

## Reglas

- Ningún valor comercial (precio, tarifa, texto, política, impuesto) se hardcodea.
- Las configuraciones son tipadas y validadas; no se admite código ejecutable ni HTML sin sanitizar.
- Sin datos reales no se inventan: los valores comerciales arrancan vacíos y las funciones que dependen de ellos
  permanecen deshabilitadas (p. ej., un método de envío sin tarifa no se ofrece).
- Valores sensibles: `es_cifrado = true`, se muestran enmascarados y jamás se devuelven al frontend.
- Toda modificación se audita con valores anteriores y nuevos (saneados).

## Estado

- `config/krea.php`: implementado (zona comercial, moneda, exigencia de 2FA).
- Tabla `configuraciones`, `App\Support\Configuracion\DefinicionesConfiguracion` (claves declaradas con reglas de
  validación y permisos por grupo) y `App\Services\Configuracion\ServicioConfiguracion` (caché, cifrado opcional,
  auditoría solo de cambios): implementados y probados.
- Grupo `empresa` (nombre comercial, razón social, RFC, régimen, domicilio fiscal, teléfono, correo, horario):
  ruta `/admin/configuracion/empresa`. Logotipo, horarios estructurados y sucursales: pendientes.

## Agregar un grupo

1. Declararlo en `DefinicionesConfiguracion::grupos()` con sus campos, reglas y permisos.
2. Registrar los permisos en `CatalogoPermisos` y ejecutar `php artisan krea:sincronizar-permisos`.
3. La ruta `admin.configuracion.edit` lo presenta automáticamente; agregar el enlace en `navegacionAdmin.ts`.

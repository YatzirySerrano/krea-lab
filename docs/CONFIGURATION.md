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

## Catálogos generales (Fase 1, implementados y probados)

| Sección                  | Ruta                                         | Permiso                                    | Uso real en el sistema                                                                                                                        |
| ------------------------ | -------------------------------------------- | ------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------- |
| Índice de configuración  | `/admin/configuracion`                       | cualquiera de los de abajo                 | Muestra solo las secciones accesibles                                                                                                         |
| Unidades de medida       | `/admin/configuracion/unidades-medida`       | `configuracion.catalogos.gestionar`        | Materiales y artículos de inventario; no se cambia magnitud ni factor si ya se usan                                                           |
| Impuestos                | `/admin/configuracion/impuestos`             | `configuracion.catalogos.gestionar`        | Productos y líneas de órdenes de compra (`impuesto_id` + copia de la tasa); tasa capturada en %, convertida con BCMath; sin tasas precargadas |
| Categorías de materiales | `/admin/configuracion/categorias-materiales` | `configuracion.catalogos.gestionar`        | Clasificación y filtros de materiales                                                                                                         |
| Folios                   | `/admin/configuracion/folios`                | `configuracion.folios.gestionar`           | Órdenes de compra y recepciones; el consecutivo solo puede aumentar (validado con bloqueo)                                                    |
| Retención de auditoría   | `/admin/configuracion/auditoria`             | `seguridad.auditoria.configurar_retencion` | Política documentada; sin depuración automática                                                                                               |
| Centro de notificaciones | `/admin/notificaciones`                      | usuario del ERP (solo las propias)         | Alertas de inventario bajo                                                                                                                    |

## Grupos de la tienda pública (Fase 3, implementados y probados)

Declarados en `DefinicionesConfiguracion`; arrancan vacíos y nada se muestra en la tienda hasta que se capturan.

| Grupo              | Ruta                                    | Permisos                                     | Campos                                                                                 | Uso                                                                                    |
| ------------------ | --------------------------------------- | -------------------------------------------- | -------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------- |
| `contacto_publico` | `/admin/configuracion/contacto_publico` | `configuracion.empresa.consultar` / `editar` | `whatsapp` (dígitos), `direccion_publica` (texto plano), `enlace_mapa` (https)         | Prop compartida `tienda.contacto` (middleware `CompartirDatosTienda`)                  |
| `redes_sociales`   | `/admin/configuracion/redes_sociales`   | `configuracion.empresa.consultar` / `editar` | `instagram`, `facebook`, `tiktok`, `youtube`, `pinterest`, `linkedin` (solo URL https) | Prop `tienda.redes` y `sameAs` del JSON-LD `Organization`                              |
| `seo`              | `/admin/configuracion/seo`              | `contenido.seo.gestionar`                    | `titulo_predeterminado` (≤70), `descripcion_predeterminada` (≤170)                     | Valores por omisión de `<title>`/meta description cuando una página no tiene los suyos |

El JSON-LD `Organization` usa solo datos configurados del grupo `empresa` (nombre comercial, correo, teléfono),
las redes capturadas y `public/brand/logo.webp` si existe; un campo vacío no se emite.

## Contenido del sitio (módulo `contenido`)

Textos, imágenes, líneas de negocio, escenas del proceso, preguntas frecuentes y anuncios se administran en
`/admin/contenido/*` (no en `configuraciones`). Las páginas tienen borrador (secciones) y versión publicada
(instantánea); las páginas legales requieren aprobación de la versión publicada (`contenido.legales.aprobar`) y
mientras tanto muestran un aviso y no se indexan. `ContenidoSeeder` crea solo estructura en borrador con textos
marcados como pendientes.

### Secciones editoriales y pie de página

- Tipos de sección adicionales: `galeria` (1 a 5 imágenes con pie; variantes `mosaico`/`franja`; efecto `parallax`
  y barrido láser opcional), `personalizacion` (pasos editables, imagen y dos botones; `pasos`/`dividida`) y `envios`
  (texto y enlace; los métodos se toman en vivo de los métodos de envío **activos** con tarifa, con costo «desde» y
  plazo solo si están capturados). Las secciones que dependen de contenido vivo (productos, colecciones, líneas,
  escenas, preguntas, galería, envíos) no se muestran si quedan vacías, y un botón hacia una página del CMS no
  publicada se oculta.
- Pie de página (`tienda.pie`): grupo `pie_pagina` (`/admin/configuracion/pie_pagina`, permisos
  `contenido.paginas.consultar`/`editar`) con descripción y leyenda; correo, teléfono y horario salen de «Datos de la
  empresa». Las columnas se generan con catálogo, cuenta y páginas publicadas (las legales solo si están aprobadas).

### Publicación inicial (`php artisan krea:publicar-contenido-inicial [--dry-run]`)

- Crea la estructura que falte, importa las fotografías de `database/seeders/medios/` a la biblioteca (mismo servicio
  de optimización: variantes WebP y `srcset`), crea las escenas del proceso si no hay ninguna y redacta las líneas de
  negocio que sigan con el resumen provisional.
- Solo reemplaza y publica páginas **intactas desde el seeder** (borrador, nunca publicadas, sin SEO y con las mismas
  secciones). Nunca toca páginas editadas o publicadas ni configuraciones. Es idempotente y se audita.
- Quedan en borrador: legales, «Nuestra historia», preguntas frecuentes y corte láser. Contacto, envíos y formas de
  pago se publican solo si hay canal de contacto, métodos de envío con tarifa o métodos de pago habilitados.
- En `local`, `DatabaseSeeder` lo ejecuta (`ContenidoInicialSeeder`). En otros entornos se ejecuta a mano.
- Las fotografías son de stock (Unsplash/Pexels, créditos en `database/seeders/medios/CREDITOS.md`), ilustran procesos
  y no trabajos de KREA LAB. Se reemplazan desde el ERP: subir la foto propia en Tienda en línea → Medios y
  elegirla en la sección, línea o escena; un archivo en uso no se puede eliminar hasta desasignarlo.

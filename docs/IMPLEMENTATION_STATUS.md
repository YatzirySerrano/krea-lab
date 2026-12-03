# Estado de implementación

Última actualización: 2026-12-02 (bloque 3). Leyenda: **Implementado y probado** · **Implementado, sin revisión
visual** · **Pendiente** · **Pendiente de credenciales** · **Diseñado (solo documento)**.

Ninguna interfaz ha sido evaluada visualmente por una persona todavía: todo lo marcado "probado" está probado a nivel
servidor, tipos, compilación y navegador automatizado (sin errores de JavaScript), no en diseño.

## Resumen por fase

| Fase                      | Estado                                                                                                                          |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| 0 — Arquitectura          | Terminada                                                                                                                       |
| 1 — Fundamentos           | **Terminada a nivel funcional.** Pendiente: revisión visual externa, preferencias de notificación por usuario y canal de correo |
| 2 — Catálogo e inventario | **Terminada a nivel funcional** (backend + frontend + pruebas). Pendiente: revisión visual y los faltantes listados abajo       |
| 3 — Tienda pública        | No iniciada (existe el layout y un inicio honesto sin catálogo)                                                                 |
| 4–9                       | No iniciadas. Finanzas: reglas y 22 escenarios documentados                                                                     |

## Fase 1

| Funcionalidad                                                                            | Estado                            | Evidencia                           |
| ---------------------------------------------------------------------------------------- | --------------------------------- | ----------------------------------- |
| Roles y permisos desde la interfaz                                                       | Implementado y probado            | `RolesTest`, `CatalogoPermisosTest` |
| Prevención de escalación de privilegios                                                  | Implementado y probado            | `EscalacionPrivilegiosTest`         |
| Usuarios: datos, roles, estado y sesiones independientes                                 | Implementado y probado            | `UsuariosTest`                      |
| Comando `krea:crear-superadministrador`                                                  | Implementado y probado            | `CrearSuperadministradorTest`       |
| Auditoría (3 capas de inmutabilidad, costos ocultos sin permiso, retención configurable) | Implementado y probado            | `AuditoriaTest`                     |
| Configuración empresarial                                                                | Implementado y probado            | `ConfiguracionTest`                 |
| Catálogos generales: unidades, impuestos, categorías de materiales, folios               | Implementado y probado            | `tests/Feature/Configuracion`       |
| Centro de notificaciones (propias, IDOR protegido, contador en el ERP)                   | Implementado y probado            | `tests/Feature/Notificaciones`      |
| Layouts de tienda y portal                                                               | Implementado, sin revisión visual | Capturas                            |
| Tema claro/oscuro respeta la cookie del servidor                                         | Corregido                         | Capturas por tema                   |

## Fase 2

| Módulo                                                                                                | Estado                                          | Evidencia                                                  |
| ----------------------------------------------------------------------------------------------------- | ----------------------------------------------- | ---------------------------------------------------------- |
| Categorías y subcategorías (árbol, sin ciclos, imagen, SEO)                                           | Implementado y probado                          | `tests/Feature/Catalogo`                                   |
| Colecciones (orden de productos)                                                                      | Implementado y probado                          | ídem                                                       |
| Atributos y valores                                                                                   | Implementado y probado                          | ídem                                                       |
| Productos (tipos, estados, publicar/despublicar/archivar, duplicar, SEO, colecciones)                 | Implementado y probado                          | `ProductosTest`                                            |
| Variantes (manuales y por combinación, SKU, dimensiones, control de inventario, historial de precios) | Implementado y probado                          | `VariantesTest`, `HistorialPreciosTest`                    |
| Precios y costos con permisos diferenciados (`editar_precios`, `consultar_costos`)                    | Implementado y probado                          | ídem                                                       |
| Fotografías y videos (subida validada o URL https de YouTube/Vimeo)                                   | Implementado y probado                          | `MultimediaPersonalizacionTest`                            |
| Personalización por producto + validador de servidor (para carrito)                                   | Implementado y probado                          | `ValidarPersonalizacionTest`                               |
| Almacenes, materiales, existencias, kardex, valoración (con permiso de costos)                        | Implementado y probado                          | `tests/Feature/Inventario`                                 |
| Ajustes, mermas, inventario inicial y transferencias (idempotentes)                                   | Implementado y probado                          | `AjustesYTransferenciasHttpTest`, `ServicioInventarioTest` |
| Concurrencia real de inventario en MySQL                                                              | Probado (multi-proceso, con prueba de mutación) | `tests/Concurrencia`                                       |
| Proveedores, contactos, artículos surtidos, historial de costos                                       | Implementado y probado                          | `ProveedoresHttpTest`                                      |
| Órdenes de compra y recepciones parciales/totales                                                     | Implementado y probado                          | `OrdenesCompraHttpTest`, `RecepcionCompraTest`             |

### Faltantes conocidos de Fase 2

- Ubicaciones internas de almacén, lotes, conteos físicos con hoja de conteo.
- Solicitudes de compra, cotizaciones de proveedor, facturas de proveedor y CxP (las CxP corresponden a Fase 6).
- Productos tipo paquete; eliminación física de variantes/productos (se desactivan/archivan); restaurar categorías eliminadas.
- Listado global de recepciones (se consultan desde la orden y los movimientos).
- Reordenamiento de multimedia con valores de `orden` repetidos puede no intercambiar posiciones.
- Límites locales de PHP (`upload_max_filesize=2M`, `post_max_size=8M`) impiden subir imágenes de 5 MB o videos de 50 MB
  en el entorno local; deben ajustarse en `php.ini` del entorno (ver `DEPLOYMENT.md` para producción).

## Base de datos

- Motor oficial: MySQL 8. Servidor local verificado: MySQL 8.0.44.
- `krea_lab` reconstruida (vacía, verificada antes) con las 38 migraciones; triggers de inmutabilidad activos.
- Bases aisladas: `krea_lab_validacion` (migraciones: fresh, rollback total, migrate) y `krea_lab_pruebas` (suite).

## Pruebas ejecutadas (2026-12-02)

| Verificación                             | Resultado                                                             |
| ---------------------------------------- | --------------------------------------------------------------------- |
| Suite en SQLite                          | 230 pruebas: 229 en verde, 1 omitida (concurrencia, solo MySQL)       |
| Suite en MySQL 8.0.44                    | 230/230 en verde, incluida la prueba de concurrencia multi-proceso    |
| Navegador (`--group=browser`)            | 4/4                                                                   |
| Capturas (`--group=capturas`)            | 29 páginas sin errores JS → 232 PNG en `storage/capturas/2026-12-02/` |
| Pint, Larastan, vue-tsc, vp check, build | Sin errores                                                           |

## Agentes utilizados (bloque 3)

| Agente                                      | Trabajo                                                                                                                                                                                                                                                                                                         |
| ------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Líder                                       | Coordinación, contratos, corrección de 5 defectos del núcleo reportados por agentes (alerta falsa en transferencias, idempotencia concurrente, índice de errores en recepciones, `impuesto_id` en líneas de OC, costos visibles en auditoría), concurrencia MySQL, validación integral, capturas, documentación |
| Catálogo (full-stack)                       | Categorías, colecciones, atributos, productos, variantes, multimedia, personalización, 41 pruebas                                                                                                                                                                                                               |
| Inventario y compras (full-stack)           | Almacenes, materiales, existencias, movimientos, proveedores, órdenes y recepciones, 37 pruebas                                                                                                                                                                                                                 |
| Configuración y notificaciones (full-stack) | Catálogos generales, folios, centro de notificaciones, corrección del tema, 31 pruebas                                                                                                                                                                                                                          |

## Pendientes y decisiones del propietario

- **Revisión visual externa** de `storage/capturas/2026-12-02/` (232 imágenes con índice).
- Recursos de marca (logotipo y colores) — la identidad actual es provisional.
- Decidir si los precios de compra (costos de proveedor) deben requerir `inventario.costos.consultar`; hoy los ve quien
  tiene permisos de compras.
- Credenciales sandbox de Openpay (Fase 4).

## Siguiente paso concreto

Fase 3 — Tienda pública: catálogo público con filtros (categorías, colecciones, atributos), detalle de producto con
variantes y personalización (usando `ValidarPersonalizacion`), CMS por secciones para el inicio, páginas
institucionales marcadas como pendientes de revisión legal, SEO (slugs, sitemap, canónicas, datos estructurados) y
evaluación de SSR para páginas comerciales.

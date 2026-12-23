# Estado de implementación

Última actualización: 2026-12-22 (bloque 4, olas 2 y 3 integradas). Leyenda: **Implementado y probado** · **Implementado, sin revisión
visual** · **Pendiente** · **Pendiente de credenciales** · **Diseñado (solo documento)**.

Ninguna interfaz ha sido evaluada visualmente por una persona todavía: todo lo marcado "probado" está probado a nivel
servidor, tipos, compilación y navegador automatizado (sin errores de JavaScript), no en diseño.

## Resumen por fase

| Fase                                                    | Estado                                                                                                                                                                                                                                                                                                                                         |
| ------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 0 — Arquitectura                                        | Terminada                                                                                                                                                                                                                                                                                                                                      |
| 1 — Fundamentos                                         | Terminada (funcional). Pendiente: revisión visual externa                                                                                                                                                                                                                                                                                      |
| 2 — Catálogo e inventario                               | Terminada (funcional), faltantes cerrados. Pendiente: revisión visual; límites de subida de PHP local                                                                                                                                                                                                                                          |
| 3 — Tienda pública, CMS y SEO                           | Implementada: catálogo, colecciones, búsqueda, ficha, CMS, SEO, carrito y checkout. Falta contenido real del propietario y revisión visual                                                                                                                                                                                                     |
| 4 — Comercio y pagos                                    | Implementado: pedidos, entregas, ventas, notas de crédito, carrito, reservas, checkout, envíos, Openpay (simulador; sandbox pendiente de credenciales), punto de venta con cajas, promociones y cupones, devoluciones, garantías y cotizaciones                                                                                                |
| 5 — Producción                                          | Implementado: recetas versionadas, tarifas, costo estándar, órdenes de producción con consumos, tiempos, varianzas y control de calidad, maquinaria y mantenimiento                                                                                                                                                                            |
| 6 — Finanzas                                            | Implementado: libro financiero, documentos de saldo, pagos, periodos, presupuestos, tablero y reportes; CxP desde recepciones y mantenimientos; depreciación; todos los escenarios documentados probados                                                                                                                                       |
| 7 — Personal                                            | Implementado (sin autoservicio del empleado ni nómina)                                                                                                                                                                                                                                                                                         |
| 8–9 — Reportes avanzados, exportaciones, endurecimiento | Implementado: 20 reportes con filtros y totales que cuadran con el tablero, tablero de inicio por permiso, CSV/XLSX/impresión con columnas sensibles omitidas, exportaciones en cola; clasificador de datos sensibles, prueba de fugas, CSP con nonce, límites de abuso, `krea:verificar-entorno`, guía VPS. Pendiente: revisión visual humana |

## Fase 1

| Funcionalidad                                                                                        | Estado                            | Evidencia                           |
| ---------------------------------------------------------------------------------------------------- | --------------------------------- | ----------------------------------- |
| Roles y permisos desde la interfaz                                                                   | Implementado y probado            | `RolesTest`, `CatalogoPermisosTest` |
| Prevención de escalación de privilegios                                                              | Implementado y probado            | `EscalacionPrivilegiosTest`         |
| Usuarios: datos, roles, estado y sesiones independientes                                             | Implementado y probado            | `UsuariosTest`                      |
| Comando `krea:crear-superadministrador`                                                              | Implementado y probado            | `CrearSuperadministradorTest`       |
| Auditoría (3 capas de inmutabilidad, costos ocultos sin permiso, retención configurable)             | Implementado y probado            | `AuditoriaTest`                     |
| Configuración empresarial                                                                            | Implementado y probado            | `ConfiguracionTest`                 |
| Catálogos generales: unidades, impuestos, categorías de materiales, folios                           | Implementado y probado            | `tests/Feature/Configuracion`       |
| Centro de notificaciones (propias, IDOR protegido, contador en el ERP) y preferencias por tipo/canal | Implementado y probado            | `tests/Feature/Notificaciones`      |
| Roles restringibles (dejan de otorgar permisos)                                                      | Implementado y probado            | `RolesTest`                         |
| Identidad de marca (paleta, Outfit/Geist, logotipo oficial, favicon) en tienda, portal, acceso y ERP | Implementado, sin revisión visual | `tests/Browser/MarcaTest.php`       |
| Tema claro/oscuro respeta la cookie del servidor                                                     | Corregido                         | Capturas por tema                   |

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

| Ubicaciones internas y lotes | Implementado y probado | `tests/Feature/Inventario` |
| Conteos físicos con hoja imprimible y ajustes idempotentes | Implementado, hoja sin revisión visual | ídem |
| Solicitudes de compra y cotizaciones de proveedor (comparativo, OC desde la ganadora) | Implementado y probado | `tests/Feature/Compras` |
| Permiso independiente de precios de adquisición | Implementado y probado | `OrdenesCompraHttpTest`, `ProveedoresHttpTest` |
| Listado global de recepciones | Implementado y probado | `OrdenesCompraHttpTest` |
| Productos tipo paquete | Implementado y probado | `tests/Feature/Catalogo` |
| Orden determinista de multimedia; restaurar categorías | Implementado y probado | `MultimediaPersonalizacionTest`, `CategoriasColeccionesAtributosTest` |

### Faltantes conocidos

- Openpay sandbox: checklist de `OPENPAY.md` §9.4 pendiente de credenciales (todo probado con el simulador y `Http::fake`).
- Autoservicio del empleado en el portal; nómina (fuera de alcance).
- Dominios de Openpay para la CSP: verificar en sandbox con `CSP_SOLO_REPORTE` (SECURITY.md §3).
- RFC de clientes persona física visible con `comercial.clientes.consultar`: decisión del propietario si exige permiso adicional.
- Devolución a proveedor (corregir la CxP de una recepción) no existe todavía.
- Gastos y transferencias manuales hacia/desde la cuenta de efectivo de una caja no pasan por la sesión de caja.
- Reembolso confirmado por la pasarela que no puede completarse porque la venta se reconoció en medio: queda
  `solicitado` con rastro; cerrarlo requiere permitir ligar la nota de crédito después (decisión de esquema).
- Entrada de producto terminado con control de lotes; reservar componentes al confirmar un pedido fabricado.
- Revisión visual humana de las capturas (`tests/Browser/CapturasTest.php`, grupo `capturas`), lector de pantalla real y zoom 200/400 %.
- Límites locales de PHP (`upload_max_filesize=2M`, `post_max_size=8M`) impiden subir imágenes de 8 MB o videos de 50 MB
  localmente; ajustar `php.ini` del entorno (no se modificó la configuración global de la máquina).

## Base de datos

- Motor oficial: MySQL 8 (local 8.0.44). 134 migraciones, una por tabla. Detalle por módulo en `docs/DATABASE.md`.
- `krea_lab` no se ha reconstruido en este bloque. Tras actualizar, ejecutar `php artisan migrate` y
  `php artisan krea:sincronizar-permisos` (decisión del propietario; no se ejecutó sobre la base principal).
- La validación `migrate:fresh --seed` + rollback total sobre `krea_lab_validacion` quedó bloqueada por el clasificador de
  permisos en la sesión del líder; cada agente la ejecutó en su base aislada `krea_lab_val_<modulo>` con éxito.

## Pruebas ejecutadas (2026-12-22)

| Verificación                               | Resultado                                                                        |
| ------------------------------------------ | -------------------------------------------------------------------------------- |
| Suite en SQLite                            | 814 pruebas: 804 en verde, 10 omitidas (concurrencia, solo MySQL)                |
| Suite en MySQL 8.0.44 (`krea_lab_pruebas`) | 814/814 en verde                                                                 |
| Navegador (`--group=browser`)              | 34/34 (incluye la portada en 1440/768/390 px, animaciones y movimiento reducido) |
| Pint, Larastan, vue-tsc, vp check, build   | Sin errores                                                                      |

## Experiencia pública completa (bloque 4)

- Causa de la portada vacía en local: la base `krea_lab` estaba desfasada (8 tablas y 18 columnas faltantes) y sin
  contenido; el seeder de contenido solo creaba borradores y no había fotografías ni secciones de personalización,
  envíos o galería. Se reconstruyó `krea_lab` con autorización del propietario (`migrate:fresh --seed`).
- `php artisan krea:publicar-contenido-inicial [--dry-run]`: publica de forma idempotente la portada, servicios y
  «Nosotros» sin tocar páginas editadas, publicadas ni configuración; legales, historia, preguntas frecuentes, contacto,
  envíos y formas de pago siguen en borrador hasta que existan sus datos. 13 fotografías de procesos con licencia
  Unsplash/Pexels (créditos en `database/seeders/medios/CREDITOS.md`), reemplazables desde el ERP.
- Secciones nuevas `galeria`, `personalizacion`, `envios`; pie administrable; encabezado con las páginas publicadas.
- Verificado en Chromium real contra la base local (1440, 768, 390 px): se corrigieron fotos bloqueadas por la CSP
  (origen del almacenamiento), fotos borrosas (`sizes` sin recorte ni parallax) y un título cortado.

## Revisión independiente y correcciones (bloque 4)

Un agente revisor (solo lectura) encontró 22 defectos en uniones entre módulos; tres agentes los corrigieron con
pruebas que los reproducen: reembolsos de pasarela en dos fases y sin doble envío, intentos de pago bajo bloqueo,
pedidos del checkout protegidos en el ERP, notas de crédito y efectivo de caja en reembolsos; consumo por ubicación y
lote (FEFO), reservas de material por OP, salidas que respetan reservas, bloqueo durante conteos, disponibilidad
única; garantías sobre ventas acreditadas, CxP de recepciones no cancelables, cobros desde documento ligados al
pedido, vínculo empleado–usuario, eliminación de cuenta de cliente con anonimización, costo de paquetes en reportes,
escalación de privilegios al editar usuarios, cierre de periodo con cobros por conciliar, revalidación de exportaciones.

## Agentes utilizados (bloque 4, ola 3)

| Agente                            | Trabajo                                                                                                                                                                                                     |
| --------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Líder                             | Contrato de propiedad, integración, devoluciones/notas de crédito de paquetes por componente, notificación de exportaciones, Content-Type antes de `nosniff`, documentación                                 |
| Reportes, tablero y exportaciones | `app/Services/Reportes`, `app/Support/Exportacion`, 20 reportes, tablero, CSV/XLSX/impresión, cola                                                                                                          |
| Integración comercial             | Cupones y promociones en línea (uso reservado→aplicado→revertido), paquetes en la venta, reembolsos ligados al intento, código de barras; corrigió carrera de cupón de un uso (`sharedLock`)                |
| Experiencia pública               | Anuncios en el layout, páginas de error con la marca, accesibilidad (axe, foco, 390 px), división de código (−83 kB gzip en la tienda), SSR verificado, capturas                                            |
| Seguridad y operación             | Clasificador de auditoría, prueba de fugas en props, CSP con nonce, límites, último superadministrador transaccional, `krea:verificar-entorno`, SECURITY.md y DEPLOYMENT.md, respaldo/restauración probados |

## Agentes utilizados (bloque 4, ola 2)

| Agente                              | Trabajo                                                                                                                                                                                                                                  |
| ----------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Líder                               | Archivos de propiedad por agente (permisos, rutas, navegación, portal), integración, prueba con fecha comercial, límite de memoria de la suite, cancelación pedido↔producción, garantías al vender, navegación del portal, documentación |
| Tienda en línea y pagos             | Carrito, reservas, checkout, envíos, Openpay y simulador, webhook, conciliación, portal de compras, periodo financiero en inventario                                                                                                     |
| Punto de venta y promociones        | Cajas, sesiones, mostrador, ticket 80 mm, motor de promociones y cupones, concurrencia                                                                                                                                                   |
| Producción e integración financiera | Órdenes de producción, costo real y varianzas, CxP de recepciones y mantenimientos, depreciación, escenarios E05/E07-B/E19-T2/E20/E21-B/E22/R11                                                                                          |
| Posventa y cotizaciones             | Devoluciones, garantías, cotizaciones versionadas con aceptación por enlace firmado                                                                                                                                                      |

## Agentes utilizados (bloque 4, ola 1)

| Agente                                            | Trabajo                                                                                                                                                                                                                                                                                      |
| ------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Líder                                             | Contratos y propiedad por módulo, contrato CMS↔componentes, cierre de pendientes de fases 1–2 (multimedia, recepciones, roles restringibles, categorías, precios de compra, preferencias de notificación), integración de ramas, renderizador editorial en la tienda, noindex, documentación |
| Identidad visual y movimiento                     | Paleta, tipografía local, logotipo, GSAP/Lenis/Three.js, hero 3D, componentes editoriales, `DESIGN_SYSTEM.md`, pruebas de navegador                                                                                                                                                          |
| Núcleo comercial y financiero                     | 22 tablas, pedidos→entrega→venta, notas de crédito, libro financiero, periodos, tablero/reportes, escenarios y concurrencia                                                                                                                                                                  |
| Personal                                          | 12 tablas, expediente, asistencia, ausencias, sueldos, datos cifrados                                                                                                                                                                                                                        |
| Maquinaria y costeo (con un fork para pantallas)  | Máquinas, mantenimiento, recetas versionadas, tarifas, costo estándar                                                                                                                                                                                                                        |
| CMS y tienda pública (con un fork para pantallas) | 7 tablas, editor por secciones, medios, catálogo público, SEO                                                                                                                                                                                                                                |
| Contenido inicial y fotografía (agente de CMS)    | Secciones `galeria`, `personalizacion`, `envios`; pie administrable (`tienda.pie`); `krea:publicar-contenido-inicial`; 13 fotografías de procesos con licencia Unsplash/Pexels                                                                                                               |
| Inventario y compras                              | Ubicaciones, lotes, conteos, solicitudes, cotizaciones, paquetes                                                                                                                                                                                                                             |

## Pendientes y decisiones del propietario

- **Revisión visual externa** de tienda, ERP y hoja de conteo (no se han evaluado capturas en este bloque).
- Textos legales aprobados, «Nuestra historia» y preguntas frecuentes (siguen en borrador). La portada, los servicios y
  «Nosotros» ya tienen contenido inicial publicado con `krea:publicar-contenido-inicial`; contacto, envíos y formas
  de pago se publican al volver a ejecutarlo cuando existan canal de contacto, métodos de envío o métodos de pago.
- Fotografías propias para sustituir las de stock (Tienda en línea → Medios).
- Credenciales sandbox de Openpay.
- Autorizar la validación destructiva sobre `krea_lab_validacion` y la sincronización de permisos en `krea_lab`.

## Siguiente paso concreto

Ola 2: carrito y reservas, checkout con Openpay (sandbox + simulador local), POS con sesiones de caja, envíos,
promociones, devoluciones y garantías, órdenes de producción, cotizaciones a clientes, portal del cliente y CxP desde recepciones.

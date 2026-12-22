# Estado de implementación

Última actualización: 2026-12-22 (bloque 4, ola 1). Leyenda: **Implementado y probado** · **Implementado, sin revisión
visual** · **Pendiente** · **Pendiente de credenciales** · **Diseñado (solo documento)**.

Ninguna interfaz ha sido evaluada visualmente por una persona todavía: todo lo marcado "probado" está probado a nivel
servidor, tipos, compilación y navegador automatizado (sin errores de JavaScript), no en diseño.

## Resumen por fase

| Fase                                                    | Estado                                                                                                                                                                                                                |
| ------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 0 — Arquitectura                                        | Terminada                                                                                                                                                                                                             |
| 1 — Fundamentos                                         | Terminada (funcional). Pendiente: revisión visual externa                                                                                                                                                             |
| 2 — Catálogo e inventario                               | Terminada (funcional), faltantes cerrados. Pendiente: revisión visual; límites de subida de PHP local                                                                                                                 |
| 3 — Tienda pública, CMS y SEO                           | Implementada: catálogo, colecciones, búsqueda, ficha, páginas del CMS, SEO. Falta carrito/checkout (ola 2) y contenido real del propietario                                                                           |
| 4 — Comercio y pagos                                    | Núcleo comercial implementado (clientes, pedidos, entregas, ventas, notas de crédito). Pendiente: carrito, reservas, checkout, Openpay, POS, envíos, devoluciones                                                     |
| 5 — Producción                                          | Recetas versionadas, tarifas, costo estándar, maquinaria y mantenimiento. Pendiente: órdenes de producción                                                                                                            |
| 6 — Finanzas                                            | Libro financiero, documentos de saldo, pagos, periodos, presupuestos, tablero y reportes de resultados/flujo; escenarios probados. Pendiente: CxP automática desde recepciones, escenarios que dependen de producción |
| 7 — Personal                                            | Implementado (sin autoservicio del empleado ni nómina)                                                                                                                                                                |
| 8–9 — Reportes avanzados, exportaciones, endurecimiento | Pendientes                                                                                                                                                                                                            |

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

- Recepciones de compra aún no llaman a `RegistrarDocumentoCompra` (CxP); movimientos de inventario sin `periodo_financiero_id`.
- Openpay (sandbox y simulador), carrito, reservas de inventario, checkout, POS y cajas, envíos, promociones, devoluciones, garantías.
- Órdenes de producción (congelar versión de receta, varianzas, bloqueo por máquina en mantenimiento).
- Portal del cliente con pedidos y pagos; autoservicio del empleado.
- `maquinas.empleado_id`, `mantenimientos_maquina.documento_saldo_id`.
- Barra de anuncios de la tienda dentro del layout (hoy se omite en páginas que abren con hero).
- SSR: compila (`npm run build:ssr`), no se ha probado en ejecución.
- Límites locales de PHP (`upload_max_filesize=2M`, `post_max_size=8M`) impiden subir imágenes de 8 MB o videos de 50 MB
  localmente; ajustar `php.ini` del entorno (no se modificó la configuración global de la máquina).

## Base de datos

- Motor oficial: MySQL 8 (local 8.0.44). 102 migraciones, una por tabla. Detalle por módulo en `docs/DATABASE.md`.
- `krea_lab` no se ha reconstruido en este bloque. Tras actualizar, ejecutar `php artisan migrate` y
  `php artisan krea:sincronizar-permisos` (decisión del propietario; no se ejecutó sobre la base principal).
- La validación `migrate:fresh --seed` + rollback total sobre `krea_lab_validacion` quedó bloqueada por el clasificador de
  permisos en la sesión del líder; cada agente la ejecutó en su base aislada `krea_lab_val_<modulo>` con éxito.

## Pruebas ejecutadas (2026-12-22)

| Verificación                               | Resultado                                                                        |
| ------------------------------------------ | -------------------------------------------------------------------------------- |
| Suite en SQLite                            | 465 pruebas: 463 en verde, 2 omitidas (concurrencia, solo MySQL)                 |
| Suite en MySQL 8.0.44 (`krea_lab_pruebas`) | 465/465 en verde, incluidas las pruebas de concurrencia de inventario y de pagos |
| Navegador (`--group=browser`)              | 12/12 (marca, móvil 390 px, movimiento reducido, transiciones)                   |
| Pint, Larastan, vue-tsc, vp check, build   | Sin errores                                                                      |

## Agentes utilizados (bloque 4, ola 1)

| Agente                                            | Trabajo                                                                                                                                                                                                                                                                                      |
| ------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Líder                                             | Contratos y propiedad por módulo, contrato CMS↔componentes, cierre de pendientes de fases 1–2 (multimedia, recepciones, roles restringibles, categorías, precios de compra, preferencias de notificación), integración de ramas, renderizador editorial en la tienda, noindex, documentación |
| Identidad visual y movimiento                     | Paleta, tipografía local, logotipo, GSAP/Lenis/Three.js, hero 3D, componentes editoriales, `DESIGN_SYSTEM.md`, pruebas de navegador                                                                                                                                                          |
| Núcleo comercial y financiero                     | 22 tablas, pedidos→entrega→venta, notas de crédito, libro financiero, periodos, tablero/reportes, escenarios y concurrencia                                                                                                                                                                  |
| Personal                                          | 12 tablas, expediente, asistencia, ausencias, sueldos, datos cifrados                                                                                                                                                                                                                        |
| Maquinaria y costeo (con un fork para pantallas)  | Máquinas, mantenimiento, recetas versionadas, tarifas, costo estándar                                                                                                                                                                                                                        |
| CMS y tienda pública (con un fork para pantallas) | 7 tablas, editor por secciones, medios, catálogo público, SEO                                                                                                                                                                                                                                |
| Inventario y compras                              | Ubicaciones, lotes, conteos, solicitudes, cotizaciones, paquetes                                                                                                                                                                                                                             |

## Pendientes y decisiones del propietario

- **Revisión visual externa** de tienda, ERP y hoja de conteo (no se han evaluado capturas en este bloque).
- Captura del contenido real del sitio y de los textos legales aprobados (el seeder solo crea borradores «Pendiente»).
- Credenciales sandbox de Openpay.
- Autorizar la validación destructiva sobre `krea_lab_validacion` y la sincronización de permisos en `krea_lab`.

## Siguiente paso concreto

Ola 2: carrito y reservas, checkout con Openpay (sandbox + simulador local), POS con sesiones de caja, envíos,
promociones, devoluciones y garantías, órdenes de producción, cotizaciones a clientes, portal del cliente y CxP desde recepciones.

# Roadmap

Cada fase se cierra solo con: código revisado, migraciones validadas en BD aislada, pruebas, tipos, lint, build,
revisión de permisos y auditoría, documentación actualizada y commit. Estado vivo en `IMPLEMENTATION_STATUS.md`.

| Fase                      | Contenido                                                                                                                                                                                                                                                                                   | Dependencias         |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------- |
| 0 — Arquitectura          | Auditoría del repo, versiones, convenciones, `CLAUDE.md`, docs base, catálogo de permisos, reglas financieras y de producción                                                                                                                                                               | —                    |
| 1 — Fundamentos           | Design System, layout ERP, roles/permisos/usuarios, auditoría, **configuración empresarial**, catálogos generales (unidades de medida, impuestos configurables), centro de notificaciones, layouts de tienda y portal                                                                       | 0                    |
| 2 — Catálogo e inventario | Categorías, colecciones, atributos, productos (tipos: terminado, bajo pedido, personalizable, con variantes, servicio, paquete), variantes, multimedia, personalización, materiales, almacenes y ubicaciones, movimientos de inventario (fuente auditable), reservas, proveedores y compras | 1                    |
| 3 — Tienda pública        | Inicio administrable (CMS por secciones), catálogo con filtros, detalle de producto, páginas institucionales (legales marcadas "pendiente de revisión"), SEO (slugs, sitemap, canónicas, datos estructurados), animaciones con `prefers-reduced-motion`                                     | 2                    |
| 4 — Comercio              | Carrito (invitado/usuario, fusión), checkout con cálculo en servidor, clientes, pedidos con estados por dimensión, ventas y POS con cajas, métodos manuales, **Openpay (sandbox + simulador local)**, promociones/cupones, envíos, portal del cliente                                       | 2, 3                 |
| 5 — Producción            | Máquinas y mantenimiento, recetas versionadas, órdenes de producción, planeación, costos estimados vs reales, cotizaciones personalizadas, control de calidad                                                                                                                               | 2, 4                 |
| 6 — Finanzas              | Cuentas y cajas, movimientos, CxC/CxP, cobros/pagos, conciliación, periodos, presupuestos, flujo de efectivo, estado de resultados gerencial                                                                                                                                                | 4, 5 (bases desde 2) |
| 7 — Personal              | Empleados (vinculables a usuarios), departamentos, puestos, horarios, asistencia, incidencias, vacaciones, documentos privados, actividades, compensaciones básicas                                                                                                                         | 1                    |
| 8 — Reportes              | Dashboard ejecutivo y reportes con fórmulas centralizadas, exportación Excel/PDF/CSV auditada                                                                                                                                                                                               | 4–7                  |
| 9 — Auditoría final       | Seguridad, rendimiento, accesibilidad WCAG 2.2 AA, responsive, SEO, integridad financiera, preparación para producción                                                                                                                                                                      | Todas                |

## Decisiones que requieren al propietario

- Recursos de marca: logotipo aprobado (SVG) en `public/brand/` y valores HEX documentados en `docs/brand/`.
- Credenciales sandbox de Openpay y métodos de pago habilitados en el contrato.
- Políticas comerciales, legales y fiscales (envíos, devoluciones, garantías, aviso de privacidad).
- Instalación de herramientas aún no aprobadas: generación de PDF/Excel, pruebas de navegador, almacenamiento S3.

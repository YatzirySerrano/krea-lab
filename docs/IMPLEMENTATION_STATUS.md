# Estado de implementación

Última actualización: 2026-12-02 (bloque 2). Leyenda: **Implementado y probado** · **Implementado, sin revisión
visual** · **Solo backend** · **Pendiente** · **Pendiente de credenciales** · **Diseñado (solo documento)**.

## Resumen por fase

| Fase | Estado |
| --- | --- |
| 0 — Arquitectura | Terminada |
| 1 — Fundamentos | Casi terminada. Falta: interfaz de catálogos generales y folios, centro de notificaciones (UI) y preferencias |
| 2 — Catálogo e inventario | **Esquema, modelos y servicios núcleo implementados y probados (solo backend).** Interfaces y controladores por módulo: siguiente bloque |
| 3–9 | No iniciadas. Finanzas: reglas y 22 escenarios documentados (`FINANCIAL_RULES.md`, `FINANCIAL_SCENARIOS.md`) |

## Fase 1

| Funcionalidad | Estado | Evidencia |
| --- | --- | --- |
| Roles y permisos desde la interfaz (crear, editar, duplicar, asignar, eliminar) | Implementado y probado | `RolesTest`, `CatalogoPermisosTest` |
| Prevención de escalación de privilegios | Implementado y probado | `EscalacionPrivilegiosTest` |
| Usuarios: datos, roles, estado y sesiones como acciones independientes | Implementado y probado | `UsuariosTest` |
| Cuentas inactivas sin permisos por ninguna vía (incluido el `Gate::before` de Spatie) | Implementado y probado | `EscalacionPrivilegiosTest` |
| Comando `krea:crear-superadministrador` | Implementado y probado | `CrearSuperadministradorTest` (creación, validación, duplicados, rol, hash, errores, modo no interactivo) |
| Auditoría con inmutabilidad en 3 capas y retención configurable sin depuración | Implementado y probado | `AuditoriaTest` |
| Configuración empresarial y de retención | Implementado y probado | `ConfiguracionTest` |
| Layouts de tienda pública y portal del cliente (shells honestos, sin contenido inventado) | Implementado, sin revisión visual | Render SSR, capturas |
| Interfaz en español de México (auth, ajustes, ERP) | Implementado | — |
| Pruebas de navegador (Pest Browser + Chromium) | Implementado y probado | `tests/Browser` (4 pruebas) |
| Capturas para revisión externa | Generadas: 112 PNG (14 páginas × 4 resoluciones × 2 temas) | `storage/capturas/2026-12-02/INDICE.md` (no versionado) |

## Fase 2 (backend)

| Funcionalidad | Estado | Evidencia |
| --- | --- | --- |
| Esquema completo (30 tablas) validado en MySQL 8.0.44 | Implementado y probado | `migrate:fresh`, rollback total, `migrate` |
| Modelos, enums, fábricas | Implementado | Larastan 0 errores |
| Servicio de inventario: movimientos inmutables, bloqueo de fila, costo promedio ponderado, sin negativos, idempotencia, transferencias | Implementado y probado | `ServicioInventarioTest` |
| Alerta de inventario bajo (notificación interna al cruzar el mínimo) | Implementado y probado | `ServicioInventarioTest` |
| Órdenes de compra con totales en servidor y folios consecutivos | Implementado y probado | `RecepcionCompraTest` |
| Recepciones parciales/totales con entradas al costo real | Implementado y probado | `RecepcionCompraTest` |
| Historial de precios de variantes | Implementado y probado | `HistorialPreciosTest` |
| Catálogos técnicos (unidades SI, series de folio) | Implementado | `CatalogosTecnicosSeeder` |
| Permisos de catálogo, inventario y compras en el catálogo | Registrados | `docs/PERMISSIONS.md` |
| Controladores e interfaces de productos, categorías, colecciones, atributos, materiales, almacenes, existencias, movimientos, proveedores y compras | **Pendiente** (siguiente bloque) | — |

## Base de datos

- Motor oficial: **MySQL 8**. Servidor local verificado: MySQL 8.0.44 (`127.0.0.1:8889`).
- `krea_lab` reconstruida con `migrate:fresh --seed` el 2026-12-02 tras verificar entorno local, nombre exacto y
  ausencia de datos (0 usuarios, sin tablas comerciales). Ver abajo la segunda reconstrucción con el esquema de Fase 2.
- Bases aisladas: `krea_lab_validacion` (migraciones) y `krea_lab_pruebas` (suite completa sobre MySQL).

## Pruebas ejecutadas (2026-12-02)

| Verificación | Resultado |
| --- | --- |
| `php artisan test --compact` (SQLite) | 121 pruebas, 427 aserciones, todas en verde |
| Misma suite sobre MySQL 8.0.44 (`krea_lab_pruebas`) | 121/121 en verde |
| Pruebas de navegador (`--group=browser`) | 4/4 en verde |
| Pint, Larastan | Sin errores |
| `npm run types:check`, `npx vp check`, `npm run build` | Sin errores |
| Revisión visual de capturas | **Pendiente de revisión externa** (el entorno no interpreta imágenes) |

## Agentes utilizados (bloque 2)

| Agente | Trabajo |
| --- | --- |
| Líder | Verificación de BD, `.gitignore`, seguridad (escalación, sesiones, cuentas inactivas), inmutabilidad, comando y sus pruebas, esquema y servicios de Fase 2, validación MySQL, documentación |
| Frontend/UI | Páginas de usuario (Crear, Detalle), formulario de roles con permisos otorgables, layouts de tienda y portal, traducción, limpieza de componentes del starter kit |
| QA | Pest Browser + Playwright (Chromium), pruebas de humo, 112 capturas con índice |
| Finanzas (Opus) | `FINANCIAL_SCENARIOS.md` (22 escenarios y conciliación) y correcciones a `FINANCIAL_RULES.md` |

## Errores y limitaciones conocidas

- `useAppearance.initializeTheme()` lee solo `localStorage`, no la cookie `appearance`: con cookie `dark` y sistema
  en claro, el cliente puede quitar el tema oscuro renderizado por el servidor (reportado por QA; pendiente).
- `PRODUCTION.md` §3.2 no lista `entrada_compra`/`entrada_devolucion`, y §1.2 vs §6.1 difieren en el costo de
  unidades rechazadas (pendiente de armonizar antes de Fase 5).
- Sin prueba de concurrencia multi-proceso (ver `TESTING.md`).
- "Activar/restringir rol" no implementado (`DECISIONS.md` #13).

## Siguiente paso concreto

1. Interfaces y controladores de Fase 2 en paralelo, con rutas en `routes/admin/{catalogo,inventario,compras,configuracion,notificaciones}.php`:
   catálogo comercial; inventario y compras; catálogos generales, folios y centro de notificaciones.
2. Corregir la inicialización del tema y regenerar capturas.

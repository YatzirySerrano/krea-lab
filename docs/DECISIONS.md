# Registro de decisiones

| #   | Fecha      | Decisión                                                                                       | Motivo                                                                                                                   |
| --- | ---------- | ---------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| 1   | 2026-12-02 | Monolito modular Laravel + Inertia/Vue existente                                               | Requisito del propietario; menor complejidad operativa                                                                   |
| 2   | 2026-12-02 | Spatie Laravel Permission 8.5.2 con modelos `Rol`/`Permiso` y columnas de metadatos            | Compatible con Laravel 13; integra con Gate/policies                                                                     |
| 3   | 2026-12-02 | Catálogo de permisos en código + sincronización idempotente                                    | Impide permisos "fantasma" creados desde la interfaz                                                                     |
| 4   | 2026-12-02 | Superadministrador vía `Gate::before` solo para nombres del catálogo                           | Mantiene reglas de policies (roles de sistema, bitácora inmutable)                                                       |
| 5   | 2026-12-02 | Dinero en centavos enteros; tarifas `DECIMAL(18,6)` con BCMath                                 | Exactitud sin floats; compatible con JS                                                                                  |
| 6   | 2026-12-02 | UTC en BD; zona comercial `America/Mexico_City` para presentación y cortes                     | Consistencia técnica + días comerciales correctos                                                                        |
| 7   | 2026-12-02 | Bitácora propia (`registros_auditoria`) en lugar de un paquete                                 | Control total de saneamiento, inmutabilidad y correlación sin dependencias                                               |
| 8   | 2026-12-02 | 2FA obligatoria para el ERP (configurable por entorno)                                         | Requisito de seguridad                                                                                                   |
| 9   | 2026-12-02 | Altas administrativas sin contraseña conocida (enlace de restablecimiento)                     | Evita contraseñas compartidas o predeterminadas                                                                          |
| 10  | 2026-12-02 | Rutas del ERP en `/admin` con verbos `crear`/`editar`                                          | URLs en español y separación de áreas                                                                                    |
| 11  | 2026-12-02 | Openpay mediante cliente `Http` de Laravel, no el SDK oficial                                  | SDK con estado estático global y sin compatibilidad declarada con PHP 8.4 (ver `docs/OPENPAY.md`)                        |
| 12  | 2026-12-02 | Paleta y tipografía (IBM Plex Sans) **provisionales**                                          | No hay recursos de marca en el repositorio                                                                               |
| 13  | 2026-12-02 | Se retiró la columna `roles.activo`                                                            | "Restringir rol" requiere resolver permisos sin roles inactivos; se implementará completo, no a medias                   |
| 14  | 2026-12-02 | Tests con SQLite en memoria + validación de migraciones en BD MySQL aislada                    | Velocidad y fidelidad sin tocar la BD del propietario                                                                    |
| 15  | 2026-12-02 | Pruebas de navegador con `pestphp/pest-plugin-browser` 5.2 + `playwright` 1.65 (solo Chromium) | Aprobado por el propietario; integrado a Pest 5 (sin segundo runner como Playwright Test), gratuito y mantenido por Pest |
| 16 | 2026-12-02 | MySQL 8 es el motor oficial; el servidor local verificado es MySQL 8.0.44 | Requisito del propietario; la mención previa a MariaDB provenía del cliente CLI |
| 17 | 2026-12-02 | `articulos_inventario` unifica materiales y variantes con existencias | Llaves únicas y FKs reales sin columnas nulas mutuamente excluyentes |
| 18 | 2026-12-02 | Costo promedio ponderado global en centavos por unidad (DECIMAL 18,6) | Exactitud, simplicidad y coherencia con dinero en centavos |
| 19 | 2026-12-02 | Inmutabilidad en tres capas (modelo, builder, triggers) para auditoría y kardex | Los eventos de Eloquent no cubren operaciones masivas ni SQL directo |
| 20 | 2026-12-02 | `registros_auditoria.usuario_id` sin FK | Un `ON DELETE SET NULL` modificaría la bitácora |
| 21 | 2026-12-02 | Nadie otorga privilegios que no posee; nadie (salvo superadmin) cambia sus propios roles | Prevención de escalación |
| 22 | 2026-12-02 | `User::hasPermissionTo()` niega todo a cuentas inactivas | El `Gate::before` de Spatie se evalúa antes que el de la aplicación |
| 23 | 2026-12-02 | Rutas del ERP divididas por módulo en `routes/admin/*.php` | Trabajo paralelo de agentes sin conflictos |


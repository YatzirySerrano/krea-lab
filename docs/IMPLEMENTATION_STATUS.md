# Estado de implementación

Última actualización: 2026-12-02. Leyenda: **Implementado y probado** · **Implementado, sin revisión visual** ·
**Pendiente** · **Pendiente de credenciales** · **Bloqueado** · **Preparado para integración** · **Diseñado (solo documento)**.

## Resumen

| Fase                           | Estado                                                                                                                                   |
| ------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------- |
| 0 — Arquitectura y preparación | Terminada                                                                                                                                |
| 1 — Fundamentos                | En curso: seguridad, auditoría y configuración empresarial listas; faltan catálogos generales, notificaciones y layouts de tienda/portal |
| 2–9                            | No iniciadas (finanzas y producción tienen reglas de diseño escritas)                                                                    |

## Funcionalidades

| Funcionalidad                                                                                                                                          | Estado                                                  | Evidencia                                                       |
| ------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------- | --------------------------------------------------------------- |
| Roles y permisos (Spatie 8.5.2, catálogo controlado, roles iniciales, sincronización)                                                                  | Implementado y probado                                  | `tests/Feature/Admin/RolesTest.php`, `CatalogoPermisosTest.php` |
| Usuarios administrativos (alta con enlace, edición, roles, activar/desactivar con motivo, protección del último superadmin)                            | Implementado y probado                                  | `UsuariosTest.php`                                              |
| Acceso al ERP (permiso + 2FA obligatoria + usuario activo), registro público solo clientes                                                             | Implementado y probado                                  | `AccesoErpTest.php`                                             |
| Auditoría transversal (servicio, trait, eventos de autenticación, correlación, saneamiento, inmutable, consulta con filtros y detalle con comparación) | Implementado y probado                                  | `AuditoriaTest.php`                                             |
| Configuración empresarial tipada (grupo `empresa`)                                                                                                     | Implementado y probado                                  | `ConfiguracionTest.php`                                         |
| Comando `krea:crear-superadministrador`                                                                                                                | Implementado; **sin prueba automatizada** (interactivo) | Revisión de código                                              |
| Traducciones es-MX (validación, auth, contraseñas, notificaciones)                                                                                     | Implementado                                            | Pruebas de Auth en verde                                        |
| Design System provisional + layout ERP + navegación por permisos + 7 páginas admin                                                                     | Implementado, **sin revisión visual**                   | `vue-tsc`, lint, build; render SSR de 6 páginas sin errores     |
| Openpay                                                                                                                                                | Diseñado (solo documento) · Pendiente de credenciales   | `docs/OPENPAY.md`                                               |
| Reglas financieras y de producción                                                                                                                     | Diseñado (solo documento)                               | `docs/FINANCIAL_RULES.md`, `docs/PRODUCTION.md`                 |
| Despliegue VPS                                                                                                                                         | Documentado; no se ha desplegado nada                   | `docs/DEPLOYMENT.md`                                            |

## Migraciones

Ver `docs/DATABASE.md`. Nuevas: `2026_12_03_000738_create_permission_tables`, `…000746_create_registros_auditoria_table`,
`…000747_create_configuraciones_table`; ampliada: `0001_01_01_000000_create_users_table` (`activo`, `ultimo_acceso_en`).
Validadas con `migrate:fresh --seed`, `rollback` y `migrate` en la BD aislada `krea_lab_validacion` (MariaDB 11.4).

**Atención:** la BD local `krea_lab` sigue con el esquema anterior (las 3 migraciones nuevas están pendientes y
`users` no tiene las columnas nuevas porque se consolidaron en la migración original). Requiere que el propietario
autorice `php artisan migrate:fresh --seed` sobre `krea_lab` (borra los datos de prueba actuales).

## Pruebas ejecutadas (2026-12-02)

| Verificación                              | Resultado                                                           |
| ----------------------------------------- | ------------------------------------------------------------------- |
| `php artisan test --compact`              | 80 pruebas, 274 aserciones, todas en verde (42 previas + 38 nuevas) |
| `vendor/bin/pint --test`                  | OK                                                                  |
| `vendor/bin/phpstan analyse`              | 0 errores                                                           |
| `npm run types:check`                     | OK                                                                  |
| `npx vp check`                            | OK (formato y lint)                                                 |
| `npm run build`                           | OK                                                                  |
| Revisión responsive / visual en navegador | **No realizada** (el entorno no interpreta imágenes)                |

## Agentes utilizados (reales)

| Agente                              | Responsabilidad                                                                    | Archivos                                                                                              |
| ----------------------------------- | ---------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| Líder (sesión principal)            | Arquitectura, esquema, backend completo de Fase 1, pruebas, integración, docs base | `app/`, `database/`, `routes/`, `tests/`, `CLAUDE.md`, varios `docs/`                                 |
| Pagos y seguridad (general-purpose) | Investigación de Openpay con fuentes oficiales                                     | `docs/OPENPAY.md`                                                                                     |
| Producción/despliegue (Sonnet)      | Guía VPS                                                                           | `docs/DEPLOYMENT.md`                                                                                  |
| UI/UX + frontend (general-purpose)  | Design System, layout ERP, componentes, páginas admin                              | `resources/css`, `resources/js/**` (no generados), `docs/DESIGN_SYSTEM.md`, `vite.config.ts` (fuente) |
| Traducciones (Sonnet)               | Español de México                                                                  | `lang/`                                                                                               |
| Finanzas/procesos (Opus)            | Reglas financieras y de producción                                                 | `docs/FINANCIAL_RULES.md`, `docs/PRODUCTION.md`                                                       |

Sin worktrees: la propiedad de archivos fue disjunta por agente. Skills consultadas: `testing-best-practices`,
`inertia-vue-development`, `tailwindcss-development`. El MCP de Laravel Boost no estuvo conectado en esta sesión.

## Errores y limitaciones conocidas

- Un usuario con `seguridad.usuarios.activar` pero sin `…editar` no puede llegar al control de activación (vive en la
  página de edición).
- "Activar/restringir rol" no implementado (ver `docs/DECISIONS.md` #13).
- Gestión de sesiones activas, exportación de auditoría y política de retención: pendientes.
- Tipografía (IBM Plex Sans) y paleta: provisionales hasta recibir recursos de marca.

## Bloqueos y dependencias del propietario

- Autorizar `migrate:fresh --seed` en `krea_lab` (ver arriba).
- Logotipo aprobado (`public/brand/`) y colores HEX (`docs/brand/`).
- Credenciales sandbox de Openpay.
- Aprobación para dependencias futuras: PDF/Excel, pruebas de navegador, S3.

## Siguiente paso concreto

Completar Fase 1: catálogos generales (unidades de medida, impuestos configurables), centro de notificaciones
(tabla `notifications` de Laravel + preferencias), layouts `StoreLayout` y `AccountLayout`, y acceso al control
de activación para quien solo tiene `seguridad.usuarios.activar`. Después iniciar Fase 2 con el esquema de catálogo e
inventario (diseñarlo primero en `docs/DATABASE.md`).

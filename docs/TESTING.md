# Pruebas

## Comandos

| Verificación                           | Comando                                                                               |
| -------------------------------------- | ------------------------------------------------------------------------------------- |
| Pruebas (SQLite en memoria, aisladas)  | `php artisan test --compact`                                                          |
| Formato PHP                            | `vendor/bin/pint --dirty --format agent`                                              |
| Análisis estático (Larastan)           | `vendor/bin/phpstan analyse --memory-limit=1G`                                        |
| Tipos TypeScript                       | `npm run types:check`                                                                 |
| Lint y formato frontend                | `npx vp check` (`npm run check:fix` para corregir)                                    |
| Compilación                            | `npm run build`                                                                       |
| Suite completa en MySQL real (aislada) | `DB_CONNECTION=mysql DB_DATABASE=krea_lab_pruebas DB_URL= php artisan test --compact` |
| Migraciones en MySQL real (aislada)    | `DB_DATABASE=krea_lab_validacion php artisan migrate:fresh --seed --force`            |

La base aislada `krea_lab_validacion` existe solo para validar migraciones; **nunca** ejecutar comandos destructivos
contra `krea_lab`.

## Convenciones

- `tests/TestCase.php` siembra `PermisosYRolesSeeder` en cada prueba con base de datos y desactiva Vite.
- Fábrica de usuarios: `User::factory()->conRol('ventas')` (incluye 2FA confirmada) y `->inactivo()`.
- Pruebas de funcionalidad (HTTP) primero; unitarias solo para lógica pura.
- No se envían correos reales: `MAIL_MAILER=array` y `Notification::fake()`.

## Cobertura actual (Fase 1)

`tests/Feature/Admin`: acceso al ERP (invitado, cliente, sin 2FA, inactivo, redirección del dashboard,
registro solo clientes, props compartidas), usuarios (alta con enlace, superadmin protegido, roles desconocidos,
auditoría de roles, desactivación con motivo, auto-desactivación, filtros), roles (catálogo controlado, roles de
sistema, eliminación con usuarios, auditoría de permisos, revocación inmediata, duplicado, solo lectura),
auditoría (permiso, saneamiento, inmutabilidad, login/fallo, correlación, filtros) y catálogo (sincronización idempotente).

## Pruebas de navegador

Herramienta: `pestphp/pest-plugin-browser` 5.2 (dev, Composer) sobre `playwright` 1.65 (dev, npm) con **solo Chromium**
(headless shell). Se eligió el plugin de Pest en lugar de Playwright Test independiente porque la suite ya es Pest 5:
mismas fábricas, `actingAs`, `RefreshDatabase` y SQLite en memoria (el servidor HTTP corre en el mismo proceso),
sin un segundo runner ni pruebas en TypeScript. Decisión #15 en `docs/DECISIONS.md`.

Instalación en una máquina nueva: `composer install && npm install && npx playwright install chromium`.

- Pruebas en `tests/Browser/` (suite `Browser` en `phpunit.xml`; configuración en `tests/Pest.php`).
- Usan los assets compilados de `public/build` (se ignora `public/hot`): ejecuta `npm run build` antes, o una página
  nueva fallará con "Unable to locate file in Vite manifest".
- Grupos `browser` y `capturas` excluidos de `php artisan test --compact` (la corrida normal no necesita navegador).
- Las capturas de fallos quedan en `tests/Browser/Screenshots/` (ignorada por git).

| Qué                                     | Comando                                                                                      |
| --------------------------------------- | -------------------------------------------------------------------------------------------- |
| Pruebas de humo (≈2 s)                  | `vendor/bin/pest tests/Browser --group=browser`                                              |
| Capturas para revisión externa (≈6 min) | `vendor/bin/pest tests/Browser/CapturasTest.php --group=capturas`                            |
| Capturas de una sola página             | `vendor/bin/pest tests/Browser/CapturasTest.php --group=capturas --filter='usuario detalle'` |

`tests/Browser/HumoTest.php`: login sin errores de JS/consola; un administrador abre panel, roles, auditoría y
configuración de empresa sin errores; un cliente recibe 403 en `/admin`; la casilla de módulo del formulario de roles
marca y desmarca todos sus permisos.

`tests/Browser/CapturasTest.php` guarda `storage/capturas/<YYYY-MM-DD>/<pagina>__<ancho>x<alto>__<tema>.png`
(390×844, 768×1024, 1440×900; claro y oscuro en el ERP vía cookie `appearance` + esquema de color del navegador;
tienda, portal y autenticación en claro) y regenera `INDICE.md` en esa carpeta (con columnas Área y Desborde).
Páginas: dataset `paginas` (escenarios con datos: tienda, portal, errores 403/404/503 y pantallas del ERP con datos) y
`paginas_erp` (todas las rutas `admin.*` GET sin parámetros, con superadministración). Cada captura verifica sin errores de
JavaScript ni de consola; un desbordamiento horizontal falla en tienda/portal y se anota en el índice en el ERP.
`storage/capturas` está ignorada por git. **Las capturas las revisa una persona**: los agentes no interpretan imágenes.

`tests/Browser/AccesibilidadTest.php`: axe-core (impacto crítico y serio), teclado, menú móvil, búsqueda, anuncios,
movimiento reducido, objetivos de 44 px y 390 px sin desbordamiento en tienda y portal (ver `DESIGN_SYSTEM.md`,
«Accesibilidad»). Escenarios compartidos en `tests/Browser/AyudasNavegador.php`.

## Pendiente

- Revisión visual responsive (390×844, 768×1024, 1440×900, 1920×1080) por una persona: el entorno de los agentes
  no interpreta imágenes.

## MySQL frente a SQLite

La suite completa se ejecuta también contra MySQL 8.0.44 en la base aislada `krea_lab_pruebas` (comando arriba).
Diferencias encontradas y cubiertas: límite de 64 caracteres en identificadores, orden normalizado de llaves JSON
(comparar objetos JSON con `toEqual`, no `toBe`), triggers con `SIGNAL SQLSTATE` y `DECIMAL` exactos.

### Concurrencia real (solo MySQL)

`tests/Concurrencia/InventarioConcurrenteTest.php` (grupo `mysql`) crea 4 procesos con `pcntl_fork` que intentan
120 salidas sobre 100 unidades. Verifica existencia final exacta en 0, 100 movimientos y saldos estrictamente
consecutivos. Se validó que la prueba **falla sin los bloqueos** (prueba de mutación: sin `lockForUpdate` el saldo
final fue 70 por actualizaciones perdidas) y pasa con ellos. Se omite automáticamente en SQLite.

```bash
DB_CONNECTION=mysql DB_DATABASE=krea_lab_pruebas DB_URL= php artisan test --compact tests/Concurrencia
```

## Capturas para revisión externa

`vendor/bin/pest tests/Browser/CapturasTest.php --group=capturas` genera `storage/capturas/<fecha>/` (no versionado):
3 resoluciones (390×844, 768×1024, 1440×900); ERP en claro y oscuro, tienda y portal en claro; `INDICE.md` con el total.
Cada captura verifica antes que la página cargue sin errores de JavaScript. Los datos de las capturas son de prueba
(fábricas) y no representan información comercial. El entorno de los agentes no interpreta imágenes: la evaluación
visual es externa.

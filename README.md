# KREA LAB — Hecho para ti

Plataforma de KREA LAB: tienda en línea, portal de clientes y ERP para la fabricación y venta de productos de
impresión 3D, grabado y corte láser y personalización.

**Estado:** en desarrollo. Consulta `docs/IMPLEMENTATION_STATUS.md` para saber qué está terminado.

## Requisitos

PHP 8.4 (bcmath, intl, mbstring, pdo_mysql), Composer 2, Node 22+, MySQL 8.0 (motor oficial; MariaDB no se considera equivalente).

## Instalación local

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate   # configura DB_* en .env
php artisan migrate --seed                         # catálogo de permisos y roles; no crea usuarios
php artisan krea:crear-superadministrador          # interactivo
composer run dev
```

El superadministrador debe activar la autenticación de dos factores (Configuración → Seguridad) para entrar al ERP en `/admin`.

## Comandos útiles

| Comando                                                  | Uso                                    |
| -------------------------------------------------------- | -------------------------------------- |
| `php artisan test --compact`                             | Pruebas                                |
| `php artisan krea:sincronizar-permisos`                  | Registrar permisos nuevos del catálogo |
| `vendor/bin/pint` · `vendor/bin/phpstan analyse`         | Formato y análisis estático            |
| `npm run types:check` · `npx vp check` · `npm run build` | Frontend                               |

## Documentación

`CLAUDE.md` (instrucciones permanentes) · `docs/ARCHITECTURE.md` · `docs/DATABASE.md` · `docs/PERMISSIONS.md` ·
`docs/SECURITY.md` · `docs/DESIGN_SYSTEM.md` · `docs/OPENPAY.md` · `docs/FINANCIAL_RULES.md` · `docs/PRODUCTION.md` ·
`docs/CONFIGURATION.md` · `docs/TESTING.md` · `docs/DEPLOYMENT.md` · `docs/DECISIONS.md` · `docs/ROADMAP.md`

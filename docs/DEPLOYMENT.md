# Despliegue y operación de KREA LAB en un VPS

> **Estado: NO se ha realizado ningún despliegue.** Esta guía está preparada de antemano y ningún comando de
> servidor se ha ejecutado contra un VPS real. Lo único probado de verdad es lo marcado como **[probado]**:
> el simulacro de respaldo/restauración (§16, sobre una base local aislada) y `php artisan krea:verificar-entorno`
> (§19, con pruebas automáticas). Valide cada paso en _staging_ antes de producción.

Supuestos: **Ubuntu 24.04 LTS**, Nginx, PHP 8.4-FPM, MySQL 8, Supervisor, Redis opcional, usuario de despliegue
`deploy`, dominio `krea-lab.example.com` (sustituir) y ruta `/var/www/krea-lab`. Pila: Laravel 13 + Inertia v3 +
Vue 3 (compilación con `npm run build`, es decir `vp build`). Cola, caché y sesiones en `database` por omisión;
disco por omisión `local` (`storage/app/private`, privado).

Índice: 1 requisitos · 2 MySQL · 3 código y permisos · 4 variables de entorno · 5 PHP-FPM · 6 Nginx · 7 HTTPS ·
8 almacenamiento · 9 colas · 10 programador · 11 Redis (opcional) · 12 correo · 13 webhook de Openpay ·
14 primer despliegue · 15 script de despliegue · 16 respaldos y restauración · 17 registros · 18 monitoreo ·
19 verificación del entorno · 20 lista de salida a producción · 21 reversión · 22 mantenimiento ·
23 privilegios de MySQL y triggers.

## 1. Requisitos del servidor

```bash
sudo apt update && sudo apt upgrade -y
sudo add-apt-repository ppa:ondrej/php -y
sudo apt install -y nginx mysql-server supervisor git unzip curl certbot python3-certbot-nginx logrotate \
  php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip \
  php8.4-bcmath php8.4-intl php8.4-gd php8.4-opcache
# Opcional: php8.4-redis redis-server (§11), php8.4-imagick
sudo apt install -y unattended-upgrades && sudo dpkg-reconfigure -plow unattended-upgrades
```

Extensiones PHP necesarias: `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `json`, `libxml`, `mbstring`, `openssl`,
`pdo_mysql`, `tokenizer`, `xml`/`xmlwriter`, `zip`, **`bcmath`** (tarifas con `BCMath\Number`), **`intl`** y
**`gd`** (o `imagick`). `pcntl` solo si se usa el servidor SSR de Inertia.

```bash
php -v | head -1                    # PHP 8.4.x
php -m | grep -Ei 'bcmath|intl|gd|mbstring|pdo_mysql|zip|curl|xml|opcache'
```

Node.js (solo para compilar; LTS 22 o superior) y Composer 2:

```bash
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash - && sudo apt install -y nodejs
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer
```

Usuario, firewall y SSH:

```bash
sudo adduser deploy && sudo usermod -aG www-data deploy
sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable   # solo 22, 80 y 443
# /etc/ssh/sshd_config: PasswordAuthentication no, PermitRootLogin no; usar llaves SSH.
sudo timedatectl set-timezone UTC                                          # el sistema guarda fechas en UTC
```

## 2. MySQL 8

`/etc/mysql/mysql.conf.d/krea.cnf`:

```ini
[mysqld]
character-set-server = utf8mb4
collation-server     = utf8mb4_unicode_ci
default-time-zone    = '+00:00'
innodb_buffer_pool_size = 512M   ; ~50 % de la RAM si el VPS es solo de BD + app
bind-address = 127.0.0.1         ; nunca exponer 3306 a Internet
```

```bash
sudo systemctl restart mysql && sudo mysql_secure_installation
```

Tres usuarios con privilegios mínimos (detalle de triggers en §23):

```sql
CREATE DATABASE krea_lab CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Migraciones (solo durante el despliegue): crea tablas y triggers de inmutabilidad.
CREATE USER 'krea_migraciones'@'127.0.0.1' IDENTIFIED BY '<SECRETO>';
GRANT ALL PRIVILEGES ON krea_lab.* TO 'krea_migraciones'@'127.0.0.1';

-- Aplicación en ejecución: sin TRIGGER, DROP ni ALTER, para que no pueda retirar los triggers.
CREATE USER 'krea_app'@'127.0.0.1' IDENTIFIED BY '<SECRETO>';
GRANT SELECT, INSERT, UPDATE, DELETE, LOCK TABLES ON krea_lab.* TO 'krea_app'@'127.0.0.1';

-- Respaldos, solo lectura.
CREATE USER 'krea_respaldo'@'localhost' IDENTIFIED BY '<SECRETO>';
GRANT SELECT, SHOW VIEW, TRIGGER, LOCK TABLES, EVENT, PROCESS ON *.* TO 'krea_respaldo'@'localhost';
FLUSH PRIVILEGES;
```

`PROCESS` es global y lo pide `mysqldump` de MySQL 8 para el volcado de tablespaces (o use `--no-tablespaces`).

## 3. Código y permisos

```bash
sudo mkdir -p /var/www/krea-lab && sudo chown deploy:www-data /var/www/krea-lab
cd /var/www/krea-lab && git clone <URL_DEL_REPOSITORIO> .
sudo chown -R deploy:www-data storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 2775 {} \;   # setgid: los archivos nuevos heredan el grupo
sudo find storage bootstrap/cache -type f -exec chmod 664 {} \;
```

El resto del código es de solo lectura para `www-data` (propietario `deploy`, modos 755/644). `.env` con modo `640`
y propietario `deploy:www-data`. `storage/app/private` (archivos de clientes, expedientes, cotizaciones de
proveedores) nunca cuelga de `public/`.

## 4. Variables de entorno

Cree `.env` en el servidor a partir de `.env.example`; nunca lo versione ni lo envíe por canales inseguros.
Los valores del ejemplo (`APP_ENV=local`, `APP_DEBUG=true`, `DB_CONNECTION=sqlite`, `MAIL_MAILER=log`) **no sirven**
en producción. Tabla sin valores; «R» = requerida en producción, «O» = opcional.

| Variable                                                                                 | R/O | Uso                                                                                                                  |
| ---------------------------------------------------------------------------------------- | --- | -------------------------------------------------------------------------------------------------------------------- |
| `APP_NAME`, `APP_URL`                                                                    | R   | Nombre y URL **https** pública                                                                                       |
| `APP_ENV`                                                                                | R   | `production` (activa HSTS, 2FA obligatoria y prohíbe el simulador de pagos)                                          |
| `APP_DEBUG`                                                                              | R   | `false`                                                                                                              |
| `APP_KEY`                                                                                | R   | `php artisan key:generate --force` una sola vez; respaldarla fuera del servidor (cifra sesiones y llaves de Openpay) |
| `APP_PREVIOUS_KEYS`                                                                      | O   | Llaves anteriores durante una rotación de `APP_KEY`                                                                  |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE`                                                      | R   | `es_MX` / `es`                                                                                                       |
| `APP_MAINTENANCE_DRIVER`                                                                 | O   | `file` en un solo VPS                                                                                                |
| `KREA_ZONA_HORARIA_COMERCIAL`                                                            | O   | Zona comercial (por omisión `America/Mexico_City`)                                                                   |
| `KREA_EXIGIR_2FA_ERP`                                                                    | O   | `true`; en producción la 2FA del ERP se exige aunque valga `false`                                                   |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`       | R   | `mysql` con el usuario `krea_app` (§2)                                                                               |
| `SESSION_DRIVER`, `SESSION_LIFETIME`                                                     | R   | `database` (o `redis`), minutos de inactividad                                                                       |
| `SESSION_SECURE_COOKIE`                                                                  | R   | `true` (por omisión ya es `true` con `APP_ENV=production`)                                                           |
| `SESSION_ENCRYPT`, `SESSION_SAME_SITE`, `SESSION_HTTP_ONLY`, `SESSION_DOMAIN`            | R   | `true`, `lax`, `true`, vacío salvo subdominios                                                                       |
| `QUEUE_CONNECTION`, `CACHE_STORE`                                                        | R   | `database` (o `redis`, §11); nunca `sync` en producción                                                              |
| `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD`, `REDIS_CLIENT`                             | O   | Solo si se usa Redis                                                                                                 |
| `BCRYPT_ROUNDS`                                                                          | R   | 12 o más                                                                                                             |
| `FILESYSTEM_DISK`                                                                        | R   | `local` (privado). Nunca `public`                                                                                    |
| `AWS_*`, `AWS_ENDPOINT`, `AWS_USE_PATH_STYLE_ENDPOINT`                                   | O   | Solo con almacenamiento S3 compatible (requiere aprobar la dependencia, §8)                                          |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME` | R   | SMTP transaccional; nunca `log` ni `array`                                                                           |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`                                                    | R   | Remitente con SPF/DKIM/DMARC                                                                                         |
| `LOG_CHANNEL`, `LOG_STACK`, `LOG_LEVEL`, `LOG_DAILY_DAYS`                                | R   | `stack`, `daily`, `warning`, días de retención                                                                       |
| `PAGOS_PASARELA`                                                                         | R   | `openpay` (el simulador solo existe en local/testing; la app no arranca con él en otro ambiente)                     |
| `OPENPAY_MERCHANT_ID`, `OPENPAY_PUBLIC_KEY`, `OPENPAY_PRIVATE_KEY`                       | O   | Respaldo cuando el ERP aún no tiene credenciales; preferir capturarlas cifradas en `/admin/tienda/pasarela`          |
| `OPENPAY_WEBHOOK_USER`, `OPENPAY_WEBHOOK_PASSWORD`                                       | O   | Respaldo de la autenticación Basic del webhook                                                                       |
| `OPENPAY_TIMEOUT`                                                                        | O   | Segundos por llamada a la API (30)                                                                                   |
| `PASSKEYS_USER_HANDLE_SECRET`                                                            | R   | Secreto de passkeys (WebAuthn)                                                                                       |
| `CSP_HABILITADA`, `CSP_SOLO_REPORTE`, `CSP_URI_REPORTE`                                  | O   | CSP activa (`true`), modo solo-reporte para staging, receptor de reportes (docs/SECURITY.md §3)                      |
| `CSP_OPENPAY_EXTRA`, `CSP_ORIGENES_IMAGENES`                                             | O   | Orígenes adicionales (separados por espacios) para Openpay en el pago y para imágenes (CDN/S3)                       |
| `HSTS_MAX_AGE`, `HSTS_INCLUIR_SUBDOMINIOS`                                               | O   | 31536000 y `true` por omisión                                                                                        |
| `VITE_APP_NAME`                                                                          | O   | Nombre en el título del navegador (se fija al compilar)                                                              |

Reglas: nunca registrar llaves reales en el repositorio, tickets ni registros; rotar cualquier secreto expuesto.
Tras cualquier cambio de `.env`: `php artisan optimize` y `php artisan queue:restart`.

## 5. PHP-FPM

Pool `/etc/php/8.4/fpm/pool.d/krea.conf` (desactive `www.conf` si no se usa):

```ini
[krea]
user = www-data
group = www-data
listen = /run/php/krea.sock
listen.owner = www-data
listen.group = www-data
pm = dynamic
pm.max_children = 12        ; ≈ (RAM disponible para PHP) / (~60 MB por proceso)
pm.start_servers = 3
pm.min_spare_servers = 2
pm.max_spare_servers = 5
pm.max_requests = 500
php_admin_value[memory_limit] = 256M
php_admin_value[upload_max_filesize] = 25M
php_admin_value[post_max_size] = 30M
php_admin_value[max_execution_time] = 60
php_admin_flag[display_errors] = off
php_admin_flag[expose_php] = off
```

OPcache en `/etc/php/8.4/fpm/conf.d/10-opcache.ini`:

```ini
opcache.enable=1
opcache.memory_consumption=192
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0   ; exige recargar FPM en cada despliegue (§15)
```

## 6. Nginx

La aplicación ya envía CSP con nonce, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`,
`X-Frame-Options` y HSTS (solo producción y HTTPS) desde `App\Http\Middleware\CabecerasSeguridad`. **No las duplique
en Nginx para las respuestas de PHP**: dos CSP se aplican a la vez (intersección) y rompen el nonce. Nginx solo añade
cabeceras a los archivos estáticos que sirve sin pasar por PHP.

`/etc/nginx/sites-available/krea-lab` (certbot añade los certificados):

```nginx
server {
    listen 80;
    server_name krea-lab.example.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name krea-lab.example.com;
    root /var/www/krea-lab/public;
    index index.php;

    client_max_body_size 25M;            # igual o menor que post_max_size
    server_tokens off;
    charset utf-8;

    gzip on;
    gzip_comp_level 5;
    gzip_min_length 1024;
    gzip_vary on;
    gzip_types text/plain text/css application/json application/javascript text/xml application/xml image/svg+xml;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location /build/ {                   # assets con hash de Vite
        expires 1y;
        add_header Cache-Control "public, immutable";
        add_header X-Content-Type-Options "nosniff" always;
        add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
        access_log off;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/krea.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;           # incluye HTTPS=on: Laravel detecta la conexión segura
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* { deny all; }   # .env, .git, etc.
    location ~* \.(sql|bak|log|ini|sh|gz|age)$ { deny all; }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/krea-lab /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

Si en el futuro hay un balanceador o CDN delante, configure los proxies de confianza (`trustProxies` en
`bootstrap/app.php`) para que `X-Forwarded-Proto` y la IP real lleguen a Laravel: los límites de abuso y la
auditoría dependen de la IP del cliente.

## 7. HTTPS con certbot

```bash
sudo certbot --nginx -d krea-lab.example.com --redirect --agree-tos -m <CORREO_ADMIN>
sudo systemctl status certbot.timer          # renovación automática
sudo certbot renew --dry-run
curl -sI https://krea-lab.example.com/login | grep -Ei 'strict-transport|content-security|x-frame'
```

Verifique la calificación en SSL Labs y que el certificado cubra el dominio registrado en Openpay.

## 8. Almacenamiento y archivos de clientes

```bash
php artisan storage:link        # solo expone storage/app/public en /storage
```

- Archivos de clientes, expedientes de personal, documentos de máquinas y cotizaciones de proveedores: disco
  **privado** (`local`, `storage/app/private`), servidos solo por rutas autenticadas y autorizadas por Policy.
- `public` solo para contenido público (imágenes de catálogo y del sitio).
- S3 compatible: `composer require league/flysystem-aws-s3-v3` **requiere aprobar la dependencia**; bucket privado,
  `AWS_*` y `FILESYSTEM_DISK=s3`. Migrar con `aws s3 sync storage/app/private s3://<BUCKET>/ --endpoint-url <ENDPOINT>`
  antes del cambio y añadir el origen del bucket a `CSP_ORIGENES_IMAGENES` si sirve imágenes.

## 9. Colas (Supervisor)

`/etc/supervisor/conf.d/krea-worker.conf`:

```ini
[program:krea-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/krea-lab/artisan queue:work database --sleep=3 --tries=3 --backoff=10 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/krea-lab/storage/logs/worker.log
stopwaitsecs=3600
```

Con Redis (§11) cambie `database` por `redis`.

```bash
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl status krea-worker:*
```

`--max-time=3600` recicla los procesos cada hora. Tras cada despliegue: `php artisan queue:restart`.
El webhook de Openpay y la conciliación dependen de la cola: sin trabajadores, los pagos quedan pendientes.

## 10. Programador (scheduler)

```bash
sudo crontab -u www-data -e
* * * * * cd /var/www/krea-lab && php artisan schedule:run >> /dev/null 2>&1
```

`php artisan schedule:list` muestra las tareas: liberación de reservas vencidas (cada minuto), conciliación de
pagos con Openpay (cada 15 min), revisión de mantenimientos (diaria) y `latido-programador` (cada minuto). El
latido guarda la hora en caché; `krea:verificar-entorno` falla si tiene más de 10 minutos (cron detenido).

## 11. Redis (opcional)

Con un solo VPS, `database` basta para cola, caché y sesiones. Redis reduce la carga de MySQL con más tráfico:

```bash
sudo apt install -y redis-server php8.4-redis
sudo sed -i 's/^# requirepass .*/requirepass <SECRETO>/; s/^bind .*/bind 127.0.0.1 -::1/' /etc/redis/redis.conf
sudo systemctl restart redis-server php8.4-fpm
```

`.env`: `REDIS_CLIENT=phpredis`, `REDIS_PASSWORD=<SECRETO>`, `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis` y
opcionalmente `SESSION_DRIVER=redis`. Ajuste Supervisor (§9). Redis nunca escucha fuera de `127.0.0.1`.

## 12. Correo

Proveedor transaccional con SPF, DKIM y DMARC para el dominio remitente. Pruebe en staging o con un destinatario propio:
`php artisan tinker --execute 'Mail::raw("prueba", fn ($m) => $m->to("<TU_CORREO>")->subject("Prueba"));'`.

## 13. Webhook de Openpay

- Ruta: `POST https://krea-lab.example.com/webhooks/openpay` (`tienda.webhooks.openpay`), sin CSRF, con
  autenticación Basic, límite por IP y procesamiento idempotente por cola (docs/OPENPAY.md §9.3).
- Debe ser **HTTPS público** (sin VPN, sin autenticación del servidor web, sin bloqueo por IP).
- Verificar desde fuera: `curl -si -X POST https://krea-lab.example.com/webhooks/openpay` → `401` (no `403`, `419` ni redirección).
- Primero sandbox en staging; no mezcle llaves de sandbox y de producción. Lista pendiente: docs/OPENPAY.md §9.4.

## 14. Primer despliegue

```bash
cd /var/www/krea-lab
composer install --no-dev --optimize-autoloader --no-interaction
cp .env.example .env && nano .env              # §4
php artisan key:generate --force
npm ci && npm run build                          # (build:ssr solo si se activa SSR)
DB_USERNAME=krea_migraciones DB_PASSWORD='<SECRETO>' php artisan migrate --force   # usuario de migraciones (§23)
php artisan db:seed --class=PermisosYRolesSeeder --force
php artisan krea:sincronizar-permisos
php artisan storage:link
php artisan optimize                             # config, rutas, eventos y vistas en caché
sudo systemctl reload php8.4-fpm
php artisan krea:crear-superadministrador        # interactivo; luego iniciar sesión y confirmar la 2FA
php artisan krea:verificar-entorno               # debe terminar sin FALLA (§19)
```

Revise `database/seeders` antes de sembrar: en producción solo catálogos base y permisos, nunca datos de
demostración ni usuarios administrativos (no se crean con seeders ni con `tinker`). El acceso a `/admin` exige
`erp.acceder` y 2FA confirmada.

## 15. Script de despliegue (casi sin tiempo de inactividad)

`/var/www/krea-lab/deploy.sh` (ejecutar como `deploy`):

```bash
#!/usr/bin/env bash
set -euo pipefail
cd /var/www/krea-lab

git rev-parse HEAD > storage/app/.ultimo_commit_desplegado

/usr/local/bin/krea-respaldo.sh                  # 1. respaldo previo (§16)

git fetch --prune origin
git pull --ff-only origin main

composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build                                    # antes de `down`: la ventana sin servicio es corta

php artisan down --retry=60 --refresh=15 || true
php artisan optimize:clear                       # con la configuración en caché se ignorarían las variables de abajo
DB_USERNAME=krea_migraciones DB_PASSWORD="$(cat /etc/krea/migraciones.secreto)" php artisan migrate --force
php artisan krea:sincronizar-permisos
php artisan optimize
php artisan up

sudo systemctl reload php8.4-fpm                 # recarga OPcache
php artisan queue:restart
php artisan krea:verificar-entorno || echo "ATENCIÓN: verificación con fallas; revisar antes de continuar"
echo "Despliegue completado: $(git rev-parse --short HEAD)"
```

`/etc/krea/migraciones.secreto` con modo 600 y propietario `deploy`. Requiere sudoers para
`systemctl reload php8.4-fpm` sin contraseña. Para cero tiempo de inactividad real, migre a releases con enlace
simbólico (Deployer/Envoyer).

## 16. Respaldos y restauración

**[probado]** El volcado y la restauración siguientes se ejecutaron el 2026-12-22 sobre la base local aislada
`krea_lab_val_seguridad` (MySQL 8.0.44, 143 tablas, 56 triggers): volcado comprimido, `DROP DATABASE`, restauración,
comparación de conteos (tablas, triggers, permisos, roles, registros de auditoría: idénticos), comprobación de que
los triggers siguen bloqueando un `UPDATE` sobre `registros_auditoria` (`ERROR 1644: Los registros de auditoria son
inmutables`) y `cmp` byte a byte de un archivo de `storage/app/private` restaurado del `tar`. El cifrado con `age` y la
copia externa con `rclone` no se probaron (no hay llaves ni remoto).

Credenciales en `/home/deploy/.my.cnf` (modo 600), nunca en la línea de comandos:

```ini
[client]
user=krea_respaldo
password="<SECRETO>"
host=localhost
```

`/usr/local/bin/krea-respaldo.sh` (modo 700, propietario `deploy`):

```bash
#!/usr/bin/env bash
set -euo pipefail
FECHA=$(date -u +%Y%m%dT%H%M%SZ)
DEST=/var/backups/krea-lab
APP=/var/www/krea-lab
umask 077
mkdir -p "$DEST"

# 1. Base de datos: transacción consistente, con rutinas, triggers y eventos.
mysqldump --single-transaction --quick --routines --triggers --events --no-tablespaces \
  --set-gtid-purged=OFF --default-character-set=utf8mb4 krea_lab | gzip -9 > "$DEST/bd-$FECHA.sql.gz"
gzip -t "$DEST/bd-$FECHA.sql.gz"

# 2. Archivos privados y públicos.
tar -C "$APP" -czf "$DEST/archivos-$FECHA.tar.gz" storage/app/private storage/app/public

# 3. Cifrado (la llave privada de age NO vive en este servidor) y copia externa (otro proveedor).
for f in "$DEST/bd-$FECHA.sql.gz" "$DEST/archivos-$FECHA.tar.gz"; do
  age -r <LLAVE_PUBLICA_AGE> -o "$f.age" "$f" && rm "$f"
done
rclone copy "$DEST" <REMOTO_RCLONE>:krea-lab-respaldos --include "*-$FECHA.*.age"

# 4. Retención local de 7 días (externa: 30 diarios + 12 mensuales por política del bucket).
find "$DEST" -type f -mtime +7 -delete
```

`--set-gtid-purged=OFF` es opción del cliente de MySQL (el de MariaDB no la reconoce; omítala con ese cliente).
Programar diario a las 03:00 UTC en el cron de `deploy` y antes de cada despliegue. Guarde `APP_KEY` y una copia del
`.env` en un gestor de secretos: sin `APP_KEY` no se descifran las credenciales de Openpay ni otros campos cifrados.

**Restauración** (ensayo trimestral en un servidor aparte; nunca la primera vez sobre producción):

```bash
age -d -i <LLAVE_PRIVADA> bd-<FECHA>.sql.gz.age > bd.sql.gz
mysql -e "CREATE DATABASE krea_lab_restauracion CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
gunzip -c bd.sql.gz | mysql krea_lab_restauracion          # usuario con privilegio TRIGGER (migraciones)
age -d -i <LLAVE_PRIVADA> archivos-<FECHA>.tar.gz.age | tar -xz -C /ruta/restauracion

# Validación mínima (la misma del ensayo probado):
mysql -N -e "SELECT COUNT(*) FROM information_schema.tables   WHERE table_schema='krea_lab_restauracion';
             SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema='krea_lab_restauracion';
             SELECT (SELECT COUNT(*) FROM krea_lab_restauracion.registros_auditoria),
                    (SELECT COUNT(*) FROM krea_lab_restauracion.pedidos),
                    (SELECT MAX(created_at) FROM krea_lab_restauracion.registros_auditoria);"
mysql krea_lab_restauracion -e "UPDATE registros_auditoria SET accion='x' LIMIT 1"   # debe fallar (trigger)
DB_DATABASE=krea_lab_restauracion php artisan migrate:status                          # todas «Ran»
```

Restaurar en producción: `php artisan down`, restaurar BD y archivos, `php artisan optimize:clear && php artisan optimize`,
`php artisan queue:restart`, `php artisan up`, `php artisan krea:verificar-entorno`. Registre el tiempo empleado (RTO)
y la antigüedad del respaldo (RPO). Después, ejecute la conciliación de pagos (`php artisan krea:conciliar-pagos`)
para recuperar cambios de estado de Openpay posteriores al respaldo.

## 17. Registros y rotación

Con `LOG_STACK=daily` Laravel rota por día y conserva `LOG_DAILY_DAYS` (14 por omisión; ajustar a 30 según política).
`/etc/logrotate.d/krea-lab` para el registro de los trabajadores:

```
/var/www/krea-lab/storage/logs/worker.log {
    weekly
    rotate 8
    compress
    missingok
    notifempty
    copytruncate
}
```

Nginx, PHP-FPM y MySQL traen su propia rotación en Ubuntu. `LOG_LEVEL=warning` en producción: `debug` puede
registrar datos sensibles. La aplicación nunca registra contraseñas, tokens, llaves ni datos de tarjeta.

## 18. Monitoreo de colas y programador

- `php artisan krea:verificar-entorno` cada 15 minutos desde el cron de `deploy`, con alerta si sale con código ≠ 0:
  `*/15 * * * * cd /var/www/krea-lab && php artisan krea:verificar-entorno > /tmp/krea-verificacion.log 2>&1 || mail -s "KREA LAB: verificación fallida" <CORREO_ADMIN> < /tmp/krea-verificacion.log`
  Detecta trabajos atascados más de 10 minutos (trabajador caído), latido del programador vencido, trabajos fallidos
  (aviso), CSP desactivada, pasarela simulada y configuración insegura.
- `sudo supervisorctl status krea-worker:*` debe mostrar `RUNNING`; `php artisan queue:failed` y
  `php artisan queue:retry <id>` para fallidos.
- `php artisan queue:monitor database:default --max=100` (programable) avisa si la cola crece.
- En el ERP: eventos de la pasarela con error (`/admin/tienda/eventos-pasarela`) e intentos de pago pendientes.
- `/up` responde 200 si la aplicación arranca: úselo en el monitor externo de disponibilidad.
- Alertas de excepciones (Sentry, Better Stack o similar) requieren aprobar la dependencia.

## 19. Verificación del entorno: `krea:verificar-entorno`

**[probado]** `php artisan krea:verificar-entorno` revisa, sin imprimir secretos, y sale con código 1 ante cualquier FALLA:

| Comprobación                                                                                                        | Severidad     |
| ------------------------------------------------------------------------------------------------------------------- | ------------- |
| `APP_ENV=production`, `APP_DEBUG=false`                                                                             | FALLA         |
| `APP_KEY` presente y válida para el cifrado                                                                         | FALLA         |
| `APP_URL` con `https://`                                                                                            | FALLA         |
| Configuración en caché (`php artisan optimize`)                                                                     | AVISO         |
| Cookie de sesión `secure`, `http_only`, SameSite `lax`/`strict`                                                     | FALLA         |
| Sesión cifrada                                                                                                      | AVISO         |
| Conexión a la BD y motor MySQL                                                                                      | FALLA         |
| Superadministrador activo con 2FA confirmada                                                                        | FALLA         |
| Catálogo de permisos sincronizado                                                                                   | FALLA         |
| Cola distinta de `sync`; ningún trabajo esperando más de 10 min                                                     | FALLA         |
| Trabajos fallidos                                                                                                   | AVISO         |
| Latido del programador de los últimos 10 min                                                                        | FALLA         |
| Pasarela distinta del simulador                                                                                     | FALLA         |
| Disco privado fuera de `public/`, escribible; disco por omisión no público; `public/storage` → `storage/app/public` | FALLA         |
| Correo saliente distinto de `log`/`array`                                                                           | FALLA         |
| Nivel de registros distinto de `debug`                                                                              | AVISO         |
| CSP habilitada / aplicada (no solo reporte); 2FA del ERP configurada                                                | FALLA / AVISO |

Pruebas: `tests/Feature/Seguridad/VerificarEntornoTest.php` (entorno correcto y cada falla crítica por separado).

## 20. Lista de verificación de salida a producción

Infraestructura y configuración

- [ ] `php artisan krea:verificar-entorno` sin FALLA (y avisos revisados).
- [ ] `APP_KEY` respaldada fuera del servidor; `.env` modo 640; `curl https://dominio/.env` → 403/404.
- [ ] MySQL: utf8mb4, UTC, tres usuarios (§2), 3306 cerrado; la app corre con `krea_app` (sin `TRIGGER`/`DROP`/`ALTER`).
- [ ] Firewall solo 22/80/443, SSH por llave, `unattended-upgrades` activo.
- [ ] HTTPS con renovación probada (`certbot renew --dry-run`); `curl -sI` muestra HSTS y CSP; SSL Labs A o mejor.
- [ ] Supervisor con trabajadores `RUNNING`; cron de `schedule:run`; `failed_jobs` vacía.
- [ ] Respaldo diario funcionando, copia externa cifrada y **restauración ensayada** (§16) con RTO/RPO anotados.
- [ ] Rotación de registros y alertas configuradas (§17–18).
- [ ] Correo real probado; SPF/DKIM/DMARC verificados.

Seguridad y accesos

- [ ] `php artisan krea:sincronizar-permisos` ejecutado tras el último despliegue.
- [ ] `php artisan krea:crear-superadministrador` ejecutado; el superadministrador inició sesión y confirmó la 2FA.
- [ ] Al menos un segundo superadministrador con 2FA (la regla del último superadministrador impide quedar sin acceso,
      pero no sustituye a una cuenta de respaldo custodiada).
- [ ] Sin seeders ni usuarios de demostración; ninguna cuenta con contraseña predeterminada.
- [ ] CSP validada en staging con `CSP_SOLO_REPORTE=true` y `CSP_URI_REPORTE` durante una compra con Openpay
      sandbox; dominios faltantes agregados a `CSP_OPENPAY_EXTRA`; luego `CSP_SOLO_REPORTE=false`.

Openpay (docs/OPENPAY.md §9.4, requiere credenciales reales de sandbox)

- [ ] Autenticación Basic + `X-Forwarded-For` contra `sandbox-api.openpay.mx`.
- [ ] Openpay.js y openpay-data.js cargan en el paso de pago con la CSP aplicada (dominios de `connect-src`/`frame-src`
      verificados y documentados en docs/SECURITY.md §3).
- [ ] Cargo con token aprobado, declinado (3001/3003) y antifraude (3005) con reintento 3DS; flujo 3DS completo.
- [ ] `order_id` duplicado (1006) y recuperación; formato real de `amount`.
- [ ] Cargo en tienda y SPEI: recibos, simulación de pago, expiración y webhook `charge.succeeded`.
- [ ] Registro del webhook, evento `verification`, reintentos/duplicados, `charge.refunded`, `charge.cancelled`,
      `charge.rescored.to.decline`.
- [ ] Reembolso total y parcial; captura parcial y cancelación de preautorización.
- [ ] Llaves capturadas cifradas en `/admin/tienda/pasarela`; `PAGOS_PASARELA=openpay`; comisiones del contrato registradas.

Negocio

- [ ] Aviso de privacidad y términos publicados desde el ERP; datos de la empresa capturados.
- [ ] Pruebas verdes en CI sobre el commit a desplegar (suite SQLite, MySQL, navegador, PHPStan, tipos, build).
- [ ] Procedimiento de reversión (§21) revisado por el equipo.

## 21. Reversión

Código:

```bash
cd /var/www/krea-lab
php artisan down --retry=60
git checkout "$(cat storage/app/.ultimo_commit_desplegado)"
composer install --no-dev --optimize-autoloader --no-interaction && npm ci && npm run build
php artisan optimize:clear && php artisan optimize
sudo systemctl reload php8.4-fpm && php artisan queue:restart
php artisan up && php artisan krea:verificar-entorno
```

Base de datos:

- Tras el primer despliegue, toda migración es **incremental y compatible hacia atrás** (columnas nulas o con valor
  por omisión; los borrados de columnas van en un despliegue posterior). Nunca se edita una migración ya ejecutada.
- Un respaldo **siempre** precede a `migrate` (§15). Si una migración daña datos: `php artisan migrate:rollback --step=1 --force`
  solo si su `down()` fue probado; si no, restaurar el respaldo (§16) aceptando la pérdida posterior al respaldo y
  conciliar pagos después.
- Si el código nuevo ya escribió datos en un esquema nuevo, no regrese el código sin revisar compatibilidad.
- La bitácora de auditoría y los movimientos de inventario son inmutables: una reversión nunca borra sus filas;
  los errores se corrigen con movimientos de reverso.

## 22. Modo mantenimiento

```bash
php artisan down --retry=60 --secret="<TOKEN_SECRETO>"   # el administrador entra con /<TOKEN_SECRETO>
php artisan up
```

Con `APP_MAINTENANCE_DRIVER=file` el modo es por servidor. Los webhooks de Openpay reciben 503 mientras dura;
Openpay reintenta, pero mantenga ventanas cortas y ejecute la conciliación al terminar.

## 23. Privilegios de MySQL y triggers de inmutabilidad

Las migraciones crean triggers que impiden modificar `registros_auditoria`, `movimientos_inventario` e
`historial_precios_variante`. Con binlog activo (predeterminado en MySQL 8), crear triggers exige `TRIGGER` y además
`SUPER` o `log_bin_trust_function_creators = 1`.

- **Usuario de migraciones** (`krea_migraciones`, solo durante el despliegue): `ALL` sobre el esquema, incluido `TRIGGER`.
- **Usuario de la aplicación** (`krea_app`, en `.env`): `SELECT, INSERT, UPDATE, DELETE, LOCK TABLES`, sin `TRIGGER`,
  `DROP` ni `ALTER`, para que la aplicación no pueda retirar los triggers.
- La restauración (§16) se ejecuta con el usuario de migraciones porque recrea los triggers.

Recordatorio final: **este documento describe un plan; ningún despliegue se ha realizado.**

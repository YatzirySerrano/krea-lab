# Despliegue de KREA LAB en producción (VPS)

> **Estado: NO se ha realizado ningún despliegue.** Este documento es una guía preparada de antemano.
> Ningún comando de aquí se ha ejecutado contra un servidor real. Valide cada paso en un
> entorno de _staging_ antes de producción.

Supuestos: VPS con **Ubuntu 24.04 LTS**, Nginx, PHP 8.4-FPM, MySQL 8, Supervisor, usuario
de despliegue `deploy`, dominio `krea-lab.example.com` (sustituir), ruta `/var/www/krea-lab`.
Pila: Laravel 13 + Inertia v3 + Vue 3 (build con `npm run build`, es decir `vp build`).
Cola y caché por defecto en `database` (ver `config/queue.php`); disco por defecto `local`
(`storage/app/private`, ver `config/filesystems.php`).

## 1. Requisitos del servidor

```bash
sudo apt update && sudo apt upgrade -y
sudo add-apt-repository ppa:ondrej/php -y
sudo apt install -y nginx mysql-server supervisor git unzip curl certbot python3-certbot-nginx \
  php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip \
  php8.4-bcmath php8.4-intl php8.4-gd php8.4-opcache
# Opcional: php8.4-imagick, php8.4-redis
```

Extensiones PHP necesarias: `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `json`, `libxml`,
`mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`/`xmlwriter`, `zip`, además de **`bcmath`**
(el sistema usa `BCMath\Number` para tarifas), **`intl`** y **`gd`** (o `imagick`) para imágenes.
`pcntl` solo se requiere si se usara el servidor SSR de Inertia. Verificar:

```bash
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
sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable
# Deshabilitar login por contraseña y de root en /etc/ssh/sshd_config; usar llaves SSH.
```

## 2. MySQL 8

Archivo `/etc/mysql/mysql.conf.d/krea.cnf`:

```ini
[mysqld]
character-set-server = utf8mb4
collation-server     = utf8mb4_unicode_ci
default-time-zone    = '+00:00'
innodb_buffer_pool_size = 512M   ; ~50% de la RAM si el VPS es solo de BD+app
bind-address = 127.0.0.1         ; nunca exponer 3306 a Internet
```

```bash
sudo systemctl restart mysql && sudo mysql_secure_installation
```

Usuario dedicado con privilegios mínimos (la app no necesita `SUPER`, `FILE` ni `GRANT`):

```sql
CREATE DATABASE krea_lab CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'krea_app'@'127.0.0.1' IDENTIFIED BY '<CONTRASEÑA_LARGA_ALEATORIA>';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES
  ON krea_lab.* TO 'krea_app'@'127.0.0.1';
-- Usuario de respaldo, solo lectura:
CREATE USER 'krea_backup'@'localhost' IDENTIFIED BY '<OTRA_CONTRASEÑA>';
GRANT SELECT, SHOW VIEW, TRIGGER, LOCK TABLES, EVENT ON krea_lab.* TO 'krea_backup'@'localhost';
FLUSH PRIVILEGES;
```

Nota: `CREATE/ALTER/DROP/INDEX/REFERENCES` son necesarios para `migrate --force`. Si prefiere
más aislamiento, use un segundo usuario solo para migraciones y quite esos permisos al usuario de runtime.

## 3. Código y permisos

```bash
sudo mkdir -p /var/www/krea-lab && sudo chown deploy:www-data /var/www/krea-lab
cd /var/www/krea-lab && git clone <URL_DEL_REPOSITORIO> .
sudo chown -R deploy:www-data storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 775 {} \;
sudo find storage bootstrap/cache -type f -exec chmod 664 {} \;
sudo chmod g+s storage bootstrap/cache      # hereda grupo en archivos nuevos
```

El resto del código debe ser de solo lectura para `www-data` (propietario `deploy`, modo 755/644).
El archivo `.env` debe tener modo `640` y propietario `deploy:www-data`.

## 4. Variables de entorno (`.env` de producción)

Cree `.env` a partir de `.env.example` **en el servidor**; nunca lo versione ni lo copie por canales inseguros.
Los valores del ejemplo (`APP_ENV=local`, `APP_DEBUG=true`, `DB_CONNECTION=sqlite`, `MAIL_MAILER=log`) **no sirven** en producción.

```dotenv
APP_NAME="KREA LAB"
APP_ENV=production
APP_KEY=                 # php artisan key:generate --force (una sola vez; respaldarla)
APP_DEBUG=false
APP_URL=https://krea-lab.example.com
APP_TIMEZONE=UTC
APP_LOCALE=es_MX
APP_FALLBACK_LOCALE=es
APP_MAINTENANCE_DRIVER=file

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=krea_lab
DB_USERNAME=krea_app
DB_PASSWORD=<SECRETO>

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
SESSION_DOMAIN=null

QUEUE_CONNECTION=database
CACHE_STORE=database
BCRYPT_ROUNDS=12

FILESYSTEM_DISK=local     # privado; cambiar a s3 si se adopta almacenamiento de objetos

MAIL_MAILER=smtp
MAIL_HOST=<SMTP_HOST>
MAIL_PORT=587
MAIL_USERNAME=<SECRETO>
MAIL_PASSWORD=<SECRETO>
MAIL_SCHEME=null
MAIL_FROM_ADDRESS="no-reply@krea-lab.example.com"
MAIL_FROM_NAME="${APP_NAME}"

# Openpay (los nombres exactos deben coincidir con config/ del módulo de pagos)
OPENPAY_MERCHANT_ID=<PLACEHOLDER>
OPENPAY_PRIVATE_KEY=<PLACEHOLDER>
OPENPAY_PUBLIC_KEY=<PLACEHOLDER>
OPENPAY_SANDBOX=false
OPENPAY_WEBHOOK_USER=<PLACEHOLDER>
OPENPAY_WEBHOOK_PASSWORD=<PLACEHOLDER>

# S3 compatible (solo si aplica)
AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_DEFAULT_REGION=
AWS_BUCKET=
AWS_ENDPOINT=
AWS_USE_PATH_STYLE_ENDPOINT=false
```

Reglas: nunca registrar llaves reales en el repositorio, tickets ni logs; rotar cualquier secreto
que se haya expuesto; usar llaves de Openpay **de producción** solo en este servidor.
Tras cualquier cambio de `.env` ejecute `php artisan config:cache` y `php artisan queue:restart`.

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
opcache.validate_timestamps=0   ; requiere reiniciar/recargar FPM en cada despliegue
```

## 6. Nginx

`/etc/nginx/sites-available/krea-lab` (certbot añadirá el bloque 443; se muestra el resultado final):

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

    # ssl_certificate / ssl_certificate_key: los gestiona certbot

    client_max_body_size 25M;            # igual o menor que post_max_size de PHP
    server_tokens off;
    charset utf-8;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Permissions-Policy "camera=(), microphone=(), geolocation=()" always;
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
    # Content-Security-Policy: definirla y probarla en staging antes de activarla.

    gzip on;
    gzip_comp_level 5;
    gzip_min_length 1024;
    gzip_vary on;
    gzip_types text/plain text/css application/json application/javascript text/xml
               application/xml image/svg+xml;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location /build/ {                   # assets con hash de Vite
        expires 1y;
        add_header Cache-Control "public, immutable";
        access_log off;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/krea.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* { deny all; }   # .env, .git, etc.
    location ~* \.(sql|bak|log|ini|sh)$ { deny all; }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/krea-lab /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

La raíz web es `public/`: nada fuera de él es accesible. Los archivos de clientes **no** deben
colgar de `public/`.

## 7. SSL con certbot

```bash
sudo certbot --nginx -d krea-lab.example.com --redirect --agree-tos -m <CORREO_ADMIN>
sudo systemctl status certbot.timer          # renovación automática
sudo certbot renew --dry-run
```

Verifique la calificación en SSL Labs y que el certificado cubra el dominio que usará Openpay.

## 8. Almacenamiento y archivos de clientes

```bash
php artisan storage:link        # solo expone storage/app/public en /storage
```

- Archivos de clientes (diseños, comprobantes, documentos): guardarlos en el disco **privado**
  (`local`, `storage/app/private`), que no es accesible por URL. Servirlos solo mediante una
  ruta autenticada y autorizada por Policy (descarga con `Storage::download` o URL temporal).
- En `public` solo contenido realmente público (imágenes de catálogo).
- **Preparación para S3 compatible** (S3, Spaces, R2, MinIO): `composer require league/flysystem-aws-s3-v3`
  (requiere aprobación de cambio de dependencias), definir las variables `AWS_*` con `AWS_ENDPOINT`
  si no es AWS, bucket **privado**, y `FILESYSTEM_DISK=s3`. Migrar archivos existentes con
  `aws s3 sync storage/app/private s3://<BUCKET>/ --endpoint-url <ENDPOINT>` antes del cambio.
  El código debe usar siempre `Storage::disk(...)`, nunca rutas absolutas.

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

```bash
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl status
```

`--max-time=3600` reinicia los workers cada hora (evita fugas de memoria). Tras cada despliegue
se ejecuta `php artisan queue:restart`. Monitoree la tabla `failed_jobs` y reintente con
`php artisan queue:retry all`. (Alternativa: unidad systemd con `Restart=always` y el mismo comando.)

## 10. Programador (scheduler)

```bash
sudo crontab -u www-data -e
* * * * * cd /var/www/krea-lab && php artisan schedule:run >> /dev/null 2>&1
```

Confirme con `php artisan schedule:list` qué tareas existen (`routes/console.php`).

## 11. Correo

Use un proveedor transaccional con SPF, DKIM y DMARC configurados para el dominio remitente.
Los correos (verificación, recuperación, pedidos) deben enviarse por cola. Pruebe con:
`php artisan tinker --execute 'Mail::raw("prueba", fn($m) => $m->to("<TU_CORREO>")->subject("Prueba"));'`
solo en staging o con un destinatario propio.

## 12. Webhook de Openpay

- La URL registrada en el panel de Openpay debe ser **HTTPS**, con certificado válido y
  **públicamente accesible** (sin VPN, sin autenticación básica del servidor web, sin restricción por IP
  que bloquee a Openpay): `https://krea-lab.example.com/<RUTA_WEBHOOK_OPENPAY>` (ruta definida por el módulo de pagos).
- La ruta debe quedar excluida de CSRF y protegida con verificación propia (usuario/contraseña del webhook
  y validación del evento consultando la API de Openpay), además de ser idempotente.
- Responder 200 rápido y procesar por cola. Registrar el `X-Correlation-Id` en los logs.
- Verificar desde fuera: `curl -I https://krea-lab.example.com/<RUTA_WEBHOOK_OPENPAY>` (no debe dar 403/redirect a login).
- Use primero el sandbox con `OPENPAY_SANDBOX=true` en staging; no mezcle llaves de sandbox y producción.

## 13. Primer despliegue

```bash
cd /var/www/krea-lab
composer install --no-dev --optimize-autoloader
cp .env.example .env && nano .env              # completar según la sección 4
php artisan key:generate --force
npm ci && npm run build                          # (build:ssr solo si se activa SSR)
php artisan migrate --force
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
sudo systemctl reload php8.4-fpm
```

Después, ejecute los seeders **solo** si son los de catálogo base y permisos (revise
`database/seeders` antes; no ejecutar seeders de datos de demostración en producción).

### Primer superadministrador

```bash
php artisan krea:crear-superadministrador
```

Es interactivo (en construcción al redactar este documento: confirme que existe con
`php artisan list krea`). Use una contraseña robusta y un correo real; el acceso a `/admin`
exige permiso `erp.acceder` y 2FA confirmada, así que configure la 2FA de inmediato.
No cree usuarios administrativos con seeders ni por `tinker`.

## 14. Script de despliegue (casi sin tiempo de inactividad)

`/var/www/krea-lab/deploy.sh` (ejecutar como `deploy`):

```bash
#!/usr/bin/env bash
set -euo pipefail
cd /var/www/krea-lab

PREV=$(git rev-parse HEAD)
echo "$PREV" > storage/app/.ultimo_commit_desplegado

# 1. Respaldo previo a migrar (sección 16)
/usr/local/bin/krea-backup.sh

git fetch --prune origin
git pull --ff-only origin main

composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build

php artisan down --retry=60 --refresh=15 || true
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
php artisan up

sudo systemctl reload php8.4-fpm     # recarga OPcache
php artisan queue:restart
echo "Despliegue completado: $(git rev-parse --short HEAD)"
```

Requiere sudoers para `systemctl reload php8.4-fpm` sin contraseña. Para tiempo de inactividad
realmente cero, migre a releases con enlace simbólico (Deployer/Envoyer); este script reduce
la ventana a los segundos de `migrate`. Compilar assets ANTES de `down` evita una ventana larga.

## 15. Rollback

Código:

```bash
cd /var/www/krea-lab
git checkout <COMMIT_ANTERIOR>      # el guardado en storage/app/.ultimo_commit_desplegado
composer install --no-dev --optimize-autoloader && npm ci && npm run build
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
sudo systemctl reload php8.4-fpm && php artisan queue:restart
```

Base de datos:

- Después del primer despliegue, **toda migración debe ser incremental y compatible hacia atrás**
  (añadir columnas nulas o con valor por defecto; separar el borrado de columnas en un despliegue posterior).
  Nunca editar una migración ya ejecutada en producción.
- Un respaldo **siempre** precede a `migrate`. Si una migración daña datos, revierta con
  `php artisan migrate:rollback --step=1 --force` solo si su `down()` fue probado; de lo contrario
  restaure el respaldo (sección 16), aceptando la pérdida de datos posteriores al respaldo.
- Si el código nuevo ya escribió datos en un esquema nuevo, no regrese el código sin revisar compatibilidad.

## 16. Respaldos y restauración

`/usr/local/bin/krea-backup.sh` (modo 700, propietario `deploy`; credenciales en `~/.my.cnf` modo 600
con el usuario `krea_backup`, nunca en la línea de comandos):

```bash
#!/usr/bin/env bash
set -euo pipefail
FECHA=$(date -u +%Y%m%dT%H%M%SZ)
DEST=/var/backups/krea-lab
mkdir -p "$DEST"

mysqldump --single-transaction --quick --routines --triggers --events \
  --default-character-set=utf8mb4 krea_lab | gzip -9 > "$DEST/db-$FECHA.sql.gz"

tar -C /var/www/krea-lab -czf "$DEST/storage-$FECHA.tar.gz" storage/app/private storage/app/public

# Cifrado (age o gpg); la llave privada NO vive en este servidor
age -r <LLAVE_PUBLICA_AGE> -o "$DEST/db-$FECHA.sql.gz.age" "$DEST/db-$FECHA.sql.gz"
age -r <LLAVE_PUBLICA_AGE> -o "$DEST/storage-$FECHA.tar.gz.age" "$DEST/storage-$FECHA.tar.gz"
rm "$DEST/db-$FECHA.sql.gz" "$DEST/storage-$FECHA.tar.gz"

# Copia externa (otro proveedor / bucket distinto al de producción)
rclone copy "$DEST" <REMOTO_RCLONE>:krea-lab-backups --include "*-$FECHA.*.age"

# Retención local: 7 días (la externa: 30 diarios + 12 mensuales vía política del bucket)
find "$DEST" -type f -mtime +7 -delete
```

Programar diario (p. ej. 03:00 UTC) en el cron de `deploy`. Respalde también, por separado y
cifrado, `APP_KEY` y una copia del `.env` en un gestor de secretos: sin `APP_KEY` los datos
cifrados y las sesiones no se pueden recuperar.

**Procedimiento de restauración (probar al menos cada trimestre en un servidor aparte, nunca sobre producción por primera vez):**

```bash
age -d -i <LLAVE_PRIVADA> db-<FECHA>.sql.gz.age | gunzip > db.sql
mysql -e "CREATE DATABASE krea_lab_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql krea_lab_restore < db.sql
age -d -i <LLAVE_PRIVADA> storage-<FECHA>.tar.gz.age | tar -xz -C /ruta/restauracion
# Validar: conteo de tablas/filas clave, un pedido reciente, apertura de un archivo de cliente.
```

Para restaurar en producción: `php artisan down`, restaurar BD y archivos, `php artisan optimize:clear`,
`php artisan up`. Registre el tiempo que toma (RTO) y la antigüedad del respaldo (RPO).

## 17. Logs y rotación

Con `LOG_STACK=daily` Laravel rota por día y conserva `LOG_DAILY_DAYS` (por defecto 14; ajuste a 30
según política). Logs adicionales: `storage/logs/worker.log` y los de Nginx/PHP-FPM.

`/etc/logrotate.d/krea-lab`:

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

Nginx y PHP-FPM ya traen su propia rotación en Ubuntu. No registre datos personales, llaves ni
tarjetas en logs. Considere alertas (Sentry, Better Stack o similar) para excepciones y `failed_jobs`.

## 18. Modo mantenimiento

```bash
php artisan down --retry=60 --secret="<TOKEN_SECRETO>"   # el admin entra con /<TOKEN_SECRETO>
php artisan up
```

Con `APP_MAINTENANCE_DRIVER=file` el modo es por servidor (suficiente para un solo VPS).
Los webhooks de Openpay recibirán 503 mientras dure; Openpay reintenta, pero mantenga ventanas cortas.

## 19. Lista de verificación previa al lanzamiento

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_TIMEZONE=UTC`, `APP_URL` con HTTPS.
- [ ] `APP_KEY` generada y respaldada fuera del servidor.
- [ ] `SESSION_SECURE_COOKIE=true`; cookies solo por HTTPS; HSTS activo.
- [ ] MySQL: utf8mb4, zona UTC, usuario de privilegios mínimos, puerto 3306 cerrado al exterior.
- [ ] `.env` modo 640, no accesible vía web (`curl https://dominio/.env` devuelve 403/404).
- [ ] `storage` y `bootstrap/cache` escribibles solo por `deploy`/`www-data`; `storage:link` creado.
- [ ] Archivos de clientes en disco privado; descarga autorizada por Policy.
- [ ] Workers activos en Supervisor; `schedule:run` en cron; `failed_jobs` vacía.
- [ ] Correo real probado; SPF/DKIM/DMARC verificados.
- [ ] Openpay: llaves de producción, webhook HTTPS público probado, idempotencia verificada, un cobro real de bajo monto reembolsado.
- [ ] Superadministrador creado (`krea:crear-superadministrador`) y 2FA confirmada.
- [ ] Sin seeders ni usuarios de demostración; sin cuentas con contraseñas por defecto.
- [ ] `php artisan config:cache route:cache view:cache event:cache` ejecutados sin error.
- [ ] Respaldo automático corriendo, copia externa cifrada y **restauración probada**.
- [ ] Rotación de logs y alertas configuradas.
- [ ] Pruebas verdes en CI (`composer ci:check`) sobre el commit a desplegar.
- [ ] Firewall (solo 22, 80, 443), SSH por llave, actualizaciones de seguridad automáticas (`unattended-upgrades`).
- [ ] Aviso de privacidad y términos publicados; plan de rollback revisado por el equipo.

Recordatorio final: **este documento describe un plan; ningún despliegue ha sido realizado.**

## Privilegios de MySQL y triggers de inmutabilidad

Las migraciones crean triggers que impiden modificar `registros_auditoria`, `movimientos_inventario` e
`historial_precios_variante`. Con el binlog activo (predeterminado en MySQL 8), crear triggers requiere el privilegio
`TRIGGER` y además `SUPER` o `log_bin_trust_function_creators = 1`.

Recomendación: dos usuarios de base de datos.

- **Usuario de migraciones** (solo durante el despliegue): `ALL` sobre el esquema, incluido `TRIGGER`.
- **Usuario de la aplicación** (en `.env` de ejecución): `SELECT, INSERT, UPDATE, DELETE, LOCK TABLES` sin
  `TRIGGER`, `DROP` ni `ALTER`, para que la aplicación no pueda retirar los triggers.

Ejecuta `php artisan migrate --force` con el usuario de migraciones y vuelve a cargar la configuración de ejecución.

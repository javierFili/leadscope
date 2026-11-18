# Guía de despliegue en servidor (producción)

Guía paso a paso para poner **Business Leads Intelligence** en un servidor propio. Está escrita para un
**VPS con Ubuntu 24.04 LTS** (Hetzner, DigitalOcean, OVH, Contabo, AWS Lightsail…), que es la opción recomendada.
Respeta las restricciones del proyecto: **sin Docker, sin Redis, sin Horizon**; colas con el driver `database`
y caché en ficheros.

> Los comandos que empiezan por `sudo` se ejecutan como administrador. Sustituye siempre los valores de ejemplo:
> `leads.tudominio.com`, `deploy`, `CAMBIA_ESTA_CONTRASEÑA`, etc.

---

## Índice

1. [Qué necesitas antes de empezar](#1-qué-necesitas-antes-de-empezar)
2. [Cómo funciona la aplicación en producción](#2-cómo-funciona-la-aplicación-en-producción)
3. [Preparar el servidor](#3-preparar-el-servidor)
4. [Instalar PHP, Composer, Node, MySQL, Nginx y Supervisor](#4-instalar-el-software)
5. [Crear la base de datos](#5-crear-la-base-de-datos)
6. [Subir el código](#6-subir-el-código)
7. [Configurar el `.env` de producción](#7-configurar-el-env-de-producción)
8. [Instalar dependencias, migrar y crear el administrador](#8-instalar-dependencias-migrar-y-crear-el-administrador)
9. [Nginx y HTTPS](#9-nginx-y-https)
10. [Workers de colas con Supervisor](#10-workers-de-colas-con-supervisor)
11. [Tareas programadas (cron)](#11-tareas-programadas-cron)
12. [Copias de seguridad](#12-copias-de-seguridad)
13. [Comprobaciones después del despliegue](#13-comprobaciones-después-del-despliegue)
14. [Actualizar la aplicación (despliegues siguientes)](#14-actualizar-la-aplicación)
15. [Seguridad del servidor y de las claves](#15-seguridad)
16. [Elegir el modelo de Claude (coste)](#16-elegir-el-modelo-de-claude)
17. [Llevar datos desde desarrollo (opcional)](#17-llevar-datos-desde-desarrollo-opcional)
18. [Solución de problemas](#18-solución-de-problemas)

---

## 1. Qué necesitas antes de empezar

| Elemento | Detalle |
|---|---|
| **Servidor** | VPS Ubuntu 24.04, **mínimo 2 vCPU, 4 GB RAM, 40 GB de disco**. Con 2 GB funciona, pero los análisis en paralelo y el build de Vite van justos. |
| **Dominio** | Un subdominio, p. ej. `leads.tudominio.com`, con un registro **A** que apunte a la IP del servidor (créalo antes del paso 9 para que HTTPS funcione). |
| **Acceso** | SSH al servidor con una clave (no contraseña). |
| **Claves de API** | `GOOGLE_PLACES_API_KEY`, `PAGESPEED_API_KEY`, `ANTHROPIC_API_KEY` (con **crédito** en la cuenta). Opcionales: SMTP para enviar emails y `GOOGLE_WEB_RISK_API_KEY`. |
| **Correo (SMTP)** | Solo si vas a enviar emails comerciales: host, puerto, usuario y contraseña de tu proveedor (Brevo, Mailgun, SES, el SMTP de tu dominio…). |

**¿Por qué no un hosting compartido (cPanel)?** La aplicación necesita procesos que se quedan corriendo
(los *workers* de las colas) y un cron cada minuto. La mayoría de hostings compartidos no lo permiten o los matan,
y los análisis, la IA y los emails se quedarían en “En cola” para siempre.

---

## 2. Cómo funciona la aplicación en producción

```
Navegador ──HTTPS──► Nginx ──► PHP-FPM (Laravel: páginas e API)
                                   │  guarda trabajos en la tabla `jobs`
                                   ▼
                     MySQL ◄── Workers (Supervisor) ──► Google Places, PageSpeed, Claude, webs analizadas, SMTP
                       ▲
                       └── Cron cada minuto: `schedule:run` (purgas de retención, reintentos de emails)
```

Hay **cuatro piezas** y las cuatro tienen que estar en marcha:

1. **Nginx + PHP-FPM**: sirve la web.
2. **MySQL**: datos y también la cola de trabajos.
3. **Workers** (`queue:work`), vigilados por **Supervisor**: hacen todo el trabajo pesado (búsquedas, análisis, IA, PDF, emails).
4. **Cron** (`schedule:run`): tareas periódicas.

Las colas que usa la aplicación son: `emails, ai, analysis, discovery, reports, default`.
**Un worker que no escuche todas estas colas deja trabajos sin procesar.**

---

## 3. Preparar el servidor

Conéctate como `root` (o con el usuario que te dé el proveedor):

```bash
ssh root@IP_DEL_SERVIDOR
```

### 3.1 Actualizar el sistema y fijar la zona horaria

```bash
apt update && apt upgrade -y
timedatectl set-timezone Europe/Madrid      # o Europe/Rome; debe coincidir con APP_TIMEZONE
apt install -y unzip git curl ca-certificates software-properties-common ufw fail2ban
```

### 3.2 Crear un usuario para desplegar (no trabajar como root)

```bash
adduser deploy                               # te pedirá una contraseña
usermod -aG sudo deploy
usermod -aG www-data deploy                  # para compartir permisos con el servidor web
mkdir -p /home/deploy/.ssh
cp ~/.ssh/authorized_keys /home/deploy/.ssh/ # reutiliza tu clave SSH
chown -R deploy:deploy /home/deploy/.ssh && chmod 700 /home/deploy/.ssh && chmod 600 /home/deploy/.ssh/authorized_keys
```

Comprueba en **otra terminal** que puedes entrar con `ssh deploy@IP_DEL_SERVIDOR` antes de seguir.

### 3.3 Cortafuegos

```bash
ufw allow OpenSSH
ufw allow 'Nginx Full'   # si da error porque Nginx aún no está instalado, repítelo después del paso 4
ufw enable
```

MySQL **no** se abre al exterior: solo lo usa la propia aplicación desde `127.0.0.1`.

### 3.4 Desactivar el acceso SSH con contraseña (recomendado)

En `/etc/ssh/sshd_config` deja `PasswordAuthentication no` y `PermitRootLogin no`, y ejecuta `systemctl restart ssh`
(solo después de comprobar que entras con la clave como `deploy`).

---

## 4. Instalar el software

A partir de aquí trabaja como `deploy` (usa `sudo` cuando se indique).

### 4.1 PHP 8.4 y extensiones

```bash
sudo add-apt-repository -y ppa:ondrej/php
sudo apt update
sudo apt install -y php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl \
  php8.4-gd php8.4-zip php8.4-bcmath php8.4-intl php8.4-opcache php8.4-readline
php -v    # debe mostrar PHP 8.4.x
```

`pcntl` viene incluida en `php8.4-cli`; la necesitan los workers para pararse limpiamente.

Ajustes de PHP-FPM recomendados. Crea `/etc/php/8.4/fpm/conf.d/99-leads.ini`:

```ini
memory_limit = 512M
max_execution_time = 120
upload_max_filesize = 20M
post_max_size = 20M
opcache.enable = 1
opcache.memory_consumption = 192
opcache.max_accelerated_files = 20000
opcache.validate_timestamps = 0
```

> Con `opcache.validate_timestamps = 0`, PHP-FPM no ve los cambios de código hasta que se recarga
> (`sudo systemctl reload php8.4-fpm`). El script de despliegue del paso 14 ya lo hace.

```bash
sudo systemctl restart php8.4-fpm
```

### 4.2 Composer

```bash
cd ~
curl -sS https://getcomposer.org/installer -o composer-setup.php
sudo php composer-setup.php --install-dir=/usr/local/bin --filename=composer
rm composer-setup.php
composer --version
```

### 4.3 Node.js 20 (solo para compilar el frontend)

```bash
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -
sudo apt install -y nodejs
node -v    # v20.x
```

> Alternativa: compilar el frontend en tu ordenador (`npm run build`) y subir la carpeta `public/build`.
> Así no necesitas Node en el servidor. Esta guía lo compila en el servidor porque es más sencillo.

### 4.4 MySQL 8

```bash
sudo apt install -y mysql-server
sudo mysql_secure_installation   # responde: validar contraseñas = sí, quitar usuarios anónimos = sí, no permitir root remoto = sí, quitar BD de test = sí
```

### 4.5 Nginx, Supervisor y Certbot

```bash
sudo apt install -y nginx supervisor certbot python3-certbot-nginx
sudo ufw allow 'Nginx Full'
```

---

## 5. Crear la base de datos

```bash
sudo mysql
```

```sql
CREATE DATABASE leads_intelligence CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'leads'@'localhost' IDENTIFIED BY 'CAMBIA_ESTA_CONTRASEÑA';
GRANT ALL PRIVILEGES ON leads_intelligence.* TO 'leads'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

Usa una contraseña larga y aleatoria (p. ej. `openssl rand -base64 24`). **No crees** en producción la base de datos
de tests (`leads_intelligence_testing`): los tests se ejecutan en tu equipo, no en el servidor.

---

## 6. Subir el código

La aplicación vivirá en `/var/www/leads`.

```bash
sudo mkdir -p /var/www/leads
sudo chown deploy:www-data /var/www/leads
```

### Opción A (recomendada): Git

El proyecto **todavía no es un repositorio Git**. En tu ordenador, dentro de la carpeta del proyecto:

```bash
git init
git add .
git commit -m "Versión inicial"
```

`.gitignore` ya excluye `.env`, `vendor/`, `node_modules/`, `public/build/` y los ficheros de `storage/`.
Revisa con `git status` que **no aparece ningún `.env`** antes del commit.

Crea un repositorio **privado** en GitHub/GitLab/Bitbucket, súbelo (`git remote add origin …` y `git push -u origin main`)
y en el servidor:

```bash
# Clave de despliegue de solo lectura para el servidor
ssh-keygen -t ed25519 -C "deploy@leads" -f ~/.ssh/id_ed25519 -N ""
cat ~/.ssh/id_ed25519.pub     # añádela al repositorio como "Deploy key" (solo lectura)

git clone git@github.com:TU_USUARIO/TU_REPO.git /var/www/leads
```

### Opción B: copiar con rsync (sin Git)

Desde tu ordenador, en la carpeta del proyecto:

```bash
rsync -avz --delete \
  --exclude '.env' --exclude '.env.*' --exclude 'vendor/' --exclude 'node_modules/' \
  --exclude 'public/build/' --exclude 'public/hot' --exclude 'storage/logs/*' \
  --exclude 'storage/framework/cache/*' --exclude 'storage/framework/sessions/*' \
  --exclude 'storage/framework/views/*' --exclude 'storage/app/*' --exclude '.git/' \
  ./ deploy@IP_DEL_SERVIDOR:/var/www/leads/
```

> **Nunca subas tu `.env` de desarrollo.** El servidor tiene su propio `.env` (paso 7).

---

## 7. Configurar el `.env` de producción

```bash
cd /var/www/leads
cp .env.example .env
nano .env
```

Valores que **tienes que cambiar** respecto a `.env.example` (el resto puede quedarse como está):

```dotenv
APP_ENV=production
APP_DEBUG=false                       # NUNCA true en producción: mostraría claves y trazas
APP_URL=https://leads.tudominio.com
APP_LOCALE=es
APP_TIMEZONE=Europe/Madrid            # o Europe/Rome

LOG_STACK=daily
LOG_LEVEL=info                        # 'debug' llena el disco

DB_DATABASE=leads_intelligence
DB_USERNAME=leads
DB_PASSWORD=CAMBIA_ESTA_CONTRASEÑA

SESSION_SECURE_COOKIE=true            # cookies solo por HTTPS

# Sin servidor de render (SSR) de Inertia en producción
INERTIA_SSR_ENABLED=false

# Proveedores
GOOGLE_PLACES_API_KEY=AIza...
PAGESPEED_API_KEY=AIza...
PAGESPEED_LOCALE=es                   # idioma de los textos de Lighthouse (it, es, en...)
ANTHROPIC_API_KEY=sk-ant-...
ANTHROPIC_MODEL=claude-haiku-5-5      # ver sección 16
ANTHROPIC_EFFORT=medium

# SMTP (solo si vas a enviar emails)
MAIL_MAILER=smtp
MAIL_HOST=smtp.tuproveedor.com
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=comercial@tudominio.com
MAIL_FROM_NAME="Tu Empresa"
```

Genera la clave de la aplicación **una sola vez**:

```bash
php artisan key:generate
```

> ⚠️ **`APP_KEY` no se puede cambiar después.** Cifra las sesiones y los enlaces de baja (*unsubscribe*) de los
> emails enviados: si cambia, los enlaces de baja de los correos ya enviados dejan de funcionar. Guarda una copia del
> `.env` en un gestor de contraseñas.

Protege el fichero:

```bash
chmod 640 .env
sudo chown deploy:www-data .env
```

> Si no vas a enviar emails todavía, deja `MAIL_MAILER=log`: los correos se escriben en el log en vez de enviarse.
> Recuerda que la aplicación **nunca envía emails sin aprobación humana y sin pasar Compliance**.

---

## 8. Instalar dependencias, migrar y crear el administrador

```bash
cd /var/www/leads

# Dependencias PHP (sin paquetes de desarrollo)
composer install --no-dev --optimize-autoloader --no-interaction

# Frontend
npm ci
npm run build

# Permisos: el servidor web y los workers escriben en storage/ y bootstrap/cache/
sudo chown -R deploy:www-data storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 2775 {} \;
sudo find storage bootstrap/cache -type f -exec chmod 664 {} \;

# Base de datos: tablas + datos de referencia (plantillas, perfiles de scoring, prompts). No crea empresas falsas.
php artisan migrate --force --seed

# Catálogo de servicios y señales de oportunidad (solo inserta lo que falta; se puede repetir)
php artisan opportunities:sync-catalog

# Primer administrador (muestra una contraseña generada UNA vez: guárdala)
php artisan users:create-admin tu@email.com --name="Tu Nombre"

# Cachés de producción (configuración, rutas, vistas, eventos)
php artisan optimize
```

> Después de `php artisan optimize`, **los cambios en `.env` no se aplican** hasta volver a ejecutar
> `php artisan optimize` (y `php artisan queue:restart` para los workers).

---

## 9. Nginx y HTTPS

### 9.1 Sitio de Nginx

Crea `/etc/nginx/sites-available/leads`:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name leads.tudominio.com;

    root /var/www/leads/public;
    index index.php;

    charset utf-8;
    client_max_body_size 20M;

    # Cabeceras de seguridad básicas
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    # Recursos compilados por Vite (nombres con hash): caché larga
    location /build/ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        try_files $uri =404;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
        fastcgi_read_timeout 120;
    }

    # Nunca servir ficheros ocultos (.env, .git...)
    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/leads /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

### 9.2 Certificado HTTPS (Let's Encrypt)

Con el registro DNS ya apuntando al servidor:

```bash
sudo certbot --nginx -d leads.tudominio.com --redirect -m tu@email.com --agree-tos -n
```

Certbot añade HTTPS, redirige HTTP a HTTPS y programa la renovación automática
(compruébalo con `sudo certbot renew --dry-run`).

Opcional, una vez que todo funcione por HTTPS: añade HSTS dentro del bloque `server` de HTTPS
(`add_header Strict-Transport-Security "max-age=31536000" always;`).

---

## 10. Workers de colas con Supervisor

Supervisor arranca los workers, los reinicia si se caen y los vuelve a lanzar si el servidor se reinicia.

Crea `/etc/supervisor/conf.d/leads-worker.conf`:

```ini
[program:leads-worker]
process_name=%(program_name)s_%(process_num)02d
command=/usr/bin/php /var/www/leads/artisan queue:work database --queue=emails,ai,analysis,discovery,reports,default --sleep=3 --tries=3 --timeout=180 --max-time=3600 --memory=256
directory=/var/www/leads
user=www-data
numprocs=3
autostart=true
autorestart=true
startsecs=1
stopasgroup=true
killasgroup=true
stopwaitsecs=200
redirect_stderr=true
stdout_logfile=/var/www/leads/storage/logs/worker.log
stdout_logfile_maxbytes=20MB
stdout_logfile_backups=5
```

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status          # deben aparecer leads-worker_00, _01 y _02 en RUNNING
```

Por qué estos valores:

| Opción | Motivo |
|---|---|
| `--queue=emails,ai,analysis,discovery,reports,default` | **Todas** las colas, por orden de prioridad. Si falta una, sus trabajos no se procesan nunca. |
| `numprocs=3` | 3 trabajos en paralelo. Con 4 GB de RAM puedes subir a 4–5; con 2 GB deja 2. |
| `--timeout=180` | Tiempo máximo por trabajo. Debe ser **menor** que `DB_QUEUE_RETRY_AFTER=300` del `.env`. |
| `--max-time=3600` / `--memory=256` | Reinicia cada worker cada hora o si supera 256 MB (evita fugas de memoria). |
| `stopwaitsecs=200` | Al parar, Supervisor espera a que termine el trabajo en curso (más que `--timeout`). |
| `user=www-data` | Mismo usuario que PHP-FPM: evita problemas de permisos en `storage/`. |

> Cuando despliegas código nuevo, los workers siguen con el código antiguo en memoria hasta que ejecutas
> `php artisan queue:restart` (lo hace el script del paso 14).

---

## 11. Tareas programadas (cron)

```bash
sudo crontab -u www-data -e
```

Añade esta línea:

```cron
* * * * * cd /var/www/leads && php artisan schedule:run >> /dev/null 2>&1
```

Tareas que ejecuta la aplicación:

| Tarea | Cuándo | Qué hace |
|---|---|---|
| `leads:enforce-source-retention` | 03:15 diario | Borra datos de proveedores cuyo plazo de retención ha vencido (política de Google Places). |
| `discovery:purge-expired-candidates` | 03:30 diario | Borra candidatos de duplicado no resueltos fuera de plazo. |
| Reintento de emails fallidos | cada hora | Reintenta envíos fallidos (solo los aprobados y elegibles). |

Compruébalo con `php artisan schedule:list`.

---

## 12. Copias de seguridad

Hay que guardar **tres cosas**: la base de datos, `storage/app` (PDF de informes generados) y el `.env`.

### 12.1 Script de copia diaria

Crea `/home/deploy/backup-leads.sh`:

```bash
#!/usr/bin/env bash
set -euo pipefail
DEST=/home/deploy/backups
STAMP=$(date +%F_%H%M)
mkdir -p "$DEST"

# Base de datos (lee usuario y contraseña de ~/.my.cnf)
mysqldump --single-transaction --quick --routines leads_intelligence | gzip > "$DEST/db_$STAMP.sql.gz"

# Ficheros generados (informes PDF)
tar -czf "$DEST/storage_$STAMP.tar.gz" -C /var/www/leads storage/app

# Conservar 14 días
find "$DEST" -type f -mtime +14 -delete
```

Credenciales para `mysqldump` en `/home/deploy/.my.cnf` (`chmod 600`):

```ini
[mysqldump]
user=leads
password=CAMBIA_ESTA_CONTRASEÑA
```

```bash
chmod +x /home/deploy/backup-leads.sh
crontab -e     # como deploy
# copia diaria a las 02:30
30 2 * * * /home/deploy/backup-leads.sh >> /home/deploy/backups/backup.log 2>&1
```

### 12.2 Copia fuera del servidor

Una copia en el mismo servidor no sirve si el servidor se pierde. Copia la carpeta `backups` a otro sitio
(snapshots del proveedor, `rclone` a un bucket S3/Backblaze, o `rsync` a otro equipo).

**Prueba a restaurar** al menos una vez:
`gunzip < db_FECHA.sql.gz | mysql -u leads -p leads_intelligence_restore_test`.

---

## 13. Comprobaciones después del despliegue

Repasa esta lista la primera vez y después de cada despliegue importante:

1. **Web**: `https://leads.tudominio.com` carga la pantalla de login con candado HTTPS.
2. **Login** con el administrador creado en el paso 8.
3. **Integraciones** (menú *Integraciones*): Places, PageSpeed y Anthropic aparecen como configuradas
   (cada clave muestra “definida”). Pulsa **Probar conexión** en Anthropic: confirma clave, modelo y crédito.
4. **Workers**: `sudo supervisorctl status` → 3 procesos en `RUNNING`.
5. **Prueba pequeña de punta a punta**: haz una búsqueda con **pocos resultados** (p. ej. 5), abre una empresa y pulsa
   **Ejecutar todos los análisis**. En unos minutos deben completarse el análisis web, la seguridad, el técnico
   y la oportunidad.
6. **Trabajos fallidos**: `php artisan queue:failed` (o la pantalla de procesos) no debe mostrar errores nuevos.
7. **Logs**: `tail -n 50 storage/logs/laravel-$(date +%F).log` sin errores (`ERROR`).
8. **Cron**: al día siguiente, el log muestra que se ejecutaron las tareas de retención.

---

## 14. Actualizar la aplicación

Crea `/var/www/leads/deploy.sh` (o guárdalo en tu repositorio) y ejecútalo como `deploy` cada vez que publiques cambios:

```bash
#!/usr/bin/env bash
set -euo pipefail
cd /var/www/leads

php artisan down --retry=30 || true          # modo mantenimiento

git pull --ff-only                           # Opción A. Con la opción B, haz antes el rsync desde tu equipo.
composer install --no-dev --optimize-autoloader --no-interaction
npm ci && npm run build

php artisan migrate --force                  # solo migraciones nuevas; nunca borra datos existentes
php artisan opportunities:sync-catalog       # añade servicios/señales nuevos del catálogo, no modifica los existentes
php artisan optimize                         # regenerar cachés con el código y .env nuevos

sudo systemctl reload php8.4-fpm             # vaciar OPcache
php artisan queue:restart                    # los workers terminan su trabajo actual y arrancan con el código nuevo

php artisan up
echo "Despliegue terminado"
```

```bash
chmod +x deploy.sh
./deploy.sh
```

Recomendaciones:
- Antes de desplegar, en tu equipo: `php artisan test` y `npm test` deben pasar.
- Haz una copia de la base de datos antes de desplegar migraciones (`/home/deploy/backup-leads.sh`).
- `php artisan queue:restart` **no** mata trabajos: cada worker termina el que está haciendo y Supervisor lo vuelve a arrancar.

---

## 15. Seguridad

**Servidor**
- `APP_DEBUG=false` siempre. Con `true`, cualquier error mostraría variables de entorno (claves) en pantalla.
- SSH solo con clave; `fail2ban` instalado (paso 3) bloquea intentos de fuerza bruta.
- MySQL solo en `localhost`; cortafuegos con únicamente SSH, 80 y 443 abiertos.
- `.env` con permisos `640` y fuera del directorio público (Nginx sirve solo `public/`).
- Actualizaciones de seguridad automáticas: `sudo apt install unattended-upgrades && sudo dpkg-reconfigure -plow unattended-upgrades`.

**Claves de API**
- En Google Cloud → *APIs y servicios* → *Credenciales*, restringe cada clave:
  - **Restricción de API**: la clave de Places solo para *Places API (New)*; la de PageSpeed solo para *PageSpeed Insights API*.
  - **Restricción de aplicación** → *Direcciones IP*: la IP pública de tu servidor. Así, si la clave se filtra, no sirve desde otro sitio.
- En Google Cloud → *Facturación* → *Presupuestos y alertas*: crea una alerta de gasto.
- En la consola de Anthropic: fija un **límite de gasto mensual** y activa la recarga automática solo si la quieres.
- Si alguna clave ha estado en un chat, un email o un repositorio, **regénerala**.

**Datos personales**
- La aplicación guarda datos de empresas y contactos: aplica el RGPD (copias cifradas o en un lugar de confianza,
  acceso solo a quien lo necesite). Las purgas de retención del paso 11 deben estar activas.

---

## 16. Elegir el modelo de Claude

La aplicación usa Claude solo para **redactar** (resúmenes, hallazgos, oportunidades comerciales y borradores de email)
a partir de datos ya calculados. Las puntuaciones son deterministas y **no dependen del modelo**.

### Precios oficiales (USD por millón de tokens)

| Modelo | ID | Entrada | Salida | Coste de la prueba de Madrid* |
|---|---|---|---|---|
| Claude Opus 5.5 (actual por defecto) | `claude-opus-5-5` | $4,00 | $20,00 | ≈ $5,25 |
| Claude Sonnet 5.5 | `claude-sonnet-5-5` | $2,00 | $10,00 | ≈ $2,62 |
| **Claude Haiku 5.5** | `claude-haiku-5-5` | **$0,10** | **$0,50** | **≈ $0,13** |

\* Calculado con el consumo real de la prueba del 12-11-2026: ~501.000 tokens de entrada y ~162.000 de salida
(55 llamadas). Haiku 5.5 mantiene ese precio en peticiones de hasta 100.000 tokens de entrada; las de esta aplicación
rondan los 9.000.

**Recomendación:** `claude-haiku-5-5` es la opción más rentable, unas **40 veces más barata que Opus**. Las tareas
de la aplicación son de extracción y redacción estructurada (JSON validado contra un esquema), lo que encaja con un
modelo pequeño. Si notas textos comerciales demasiado pobres, sube a `claude-sonnet-5-5`
(la mitad que Opus) y mantén `ANTHROPIC_EFFORT=medium`.

### Cómo cambiarlo

Dos formas; la segunda manda sobre la primera:

1. **En el `.env`** (valor por defecto):
   ```dotenv
   ANTHROPIC_MODEL=claude-haiku-5-5
   ANTHROPIC_EFFORT=medium
   ```
   y después `php artisan optimize && php artisan queue:restart`.
2. **Desde la aplicación**: *Configuración → IA → Modelo*. Se guarda en la base de datos y se aplica en el siguiente análisis
   sin reiniciar nada. Si alguna vez guardas esa pantalla, ese valor tiene prioridad sobre el `.env`.

Notas:
- El “fallback” automático ante rechazos (`ANTHROPIC_REFUSAL_FALLBACK`) solo se envía a los modelos que lo admiten;
  con Haiku 5.5 la aplicación no lo envía (Haiku no lo soporta).
- Los límites de longitud de cada campo se comunican al modelo y se validan al recibir la respuesta; si una respuesta no
  cumple el esquema se rechaza (nunca se guarda a medias).
- La cuenta de Anthropic necesita **crédito**: sin saldo, los análisis de IA fallan con el mensaje
  “La cuenta de Anthropic se ha quedado sin crédito”, y el resto de análisis siguen funcionando.

---

## 17. Llevar datos desde desarrollo (opcional)

Si quieres conservar las empresas y análisis de tu equipo (por ejemplo, la prueba de Madrid):

```bash
# En tu equipo
mysqldump --single-transaction leads_intelligence | gzip > leads_dev.sql.gz
scp leads_dev.sql.gz deploy@IP_DEL_SERVIDOR:~

# En el servidor, ANTES de crear el administrador (paso 8), con la base de datos vacía
gunzip < ~/leads_dev.sql.gz | mysql -u leads -p leads_intelligence
php artisan migrate --force          # aplica solo lo que falte
```

- Los usuarios de desarrollo vendrán incluidos: cambia sus contraseñas o crea un administrador nuevo.
- No hace falta copiar el `APP_KEY` de desarrollo (aún no se han enviado emails con enlaces de baja). Las sesiones
  abiertas en desarrollo simplemente dejarán de valer.
- Los datos de Google Places tienen plazo de retención: la purga diaria los irá eliminando cuando venzan, igual que en desarrollo.

Si prefieres empezar de cero, sáltate esta sección.

---

## 18. Solución de problemas

| Síntoma | Causa probable | Solución |
|---|---|---|
| **Error 500** en blanco | Permisos de `storage/` o `.env` mal configurado | `tail -n 50 storage/logs/laravel-*.log`; repite los permisos del paso 8; `php artisan optimize`. |
| **“Vite manifest not found”** | No se compiló el frontend | `npm ci && npm run build`. |
| Búsquedas o análisis **siempre “En cola”** | Workers parados o sin todas las colas | `sudo supervisorctl status`; revisa que el comando tenga `--queue=emails,ai,analysis,discovery,reports,default`. |
| Cambié el `.env` y **no hace caso** | La configuración está en caché | `php artisan optimize && php artisan queue:restart`. |
| Código nuevo **no se refleja** | OPcache o workers con código antiguo | `sudo systemctl reload php8.4-fpm && php artisan queue:restart`. |
| Integraciones muestran clave **“ausente”** | La clave no está en `.env` o la caché es antigua | Revisa `.env`, luego `php artisan optimize`. |
| IA falla con **“sin crédito”** | Saldo agotado en Anthropic | Recarga en console.anthropic.com → *Plans & Billing* y relanza el análisis desde la ficha. |
| IA falla con **“model not found”** | `ANTHROPIC_MODEL` mal escrito | Usa uno de: `claude-haiku-5-5`, `claude-sonnet-5-5`, `claude-opus-5-5`. |
| PageSpeed: **“timed out”** o `NO_FCP` | Web lenta o que no muestra contenido a Lighthouse | Es un problema de la web analizada; el análisis queda como fallido o parcial y puede relanzarse. |
| Places devuelve **403 / PERMISSION_DENIED** | API no habilitada o clave restringida a otra IP | Habilita *Places API (New)* y revisa la restricción de IP de la clave. |
| **No llegan emails** | SMTP mal configurado o `MAIL_MAILER=log` | *Integraciones → SMTP → Probar conexión*; revisa `storage/logs/outreach-*.log`. |
| Trabajos **“attempted too many times”** | Un worker se reinició a mitad de un trabajo | Relanza desde la ficha de la empresa (o `php artisan queue:retry all`). |
| Disco lleno | Logs en `debug` o copias sin rotar | `LOG_LEVEL=info`; los logs diarios se conservan 30 días; revisa `/home/deploy/backups`. |

Comandos útiles:

```bash
sudo supervisorctl status                       # estado de los workers
sudo supervisorctl restart leads-worker:*       # reiniciar workers
php artisan queue:failed                        # trabajos fallidos
php artisan queue:retry all                     # reintentarlos
php artisan schedule:list                       # tareas programadas
tail -f storage/logs/laravel-$(date +%F).log    # log en directo
tail -f storage/logs/worker.log                 # salida de los workers
```

Logs por contexto en `storage/logs/`: `integrations`, `discovery`, `analysis`, `ai`, `outreach`, `reports`, `queue`.
Para seguir un proceso concreto, busca su `correlation_id` en todos ellos.

## Empezar de cero (borrar leads y todo lo generado)
`php artisan app:reset-lead-data --dry-run` muestra qué se borraría; sin `--dry-run` pide confirmación (en producción exige `--force`).
Borra leads, discovery, análisis (web, técnico, IA), oportunidades, puntuaciones, informes (+ PDFs en `storage/app/private/reports`),
borradores/envíos de email, actividad, procesos y la cola. Conserva usuarios, ajustes, plantillas, catálogos, perfiles de scoring,
versiones de prompts, el registro de uso de proveedores y Compliance (bajas, supresiones, consentimientos; `--with-compliance` los borra también).
Después: `php artisan queue:restart`.

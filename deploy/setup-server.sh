#!/usr/bin/env bash
# Setup VPS Ubuntu 24.04 untuk Our Plan (Laravel + Vite PWA).
# Jalankan sebagai root, bertahap:
#
#   bash setup-server.sh system <domain>          # 1. paket, user, DB, Nginx, worker, cron, kunci SSH
#   bash setup-server.sh app    <domain>          # 2. clone repo, .env, build, migrate
#   bash setup-server.sh ssl    <domain> <email>  # 3. HTTPS Let's Encrypt (setelah DNS mengarah ke VPS)
#
# Di antara tahap 1 dan 2: pasang deploy key di GitHub (lihat output tahap 1).
set -euo pipefail

STAGE="${1:-}"
DOMAIN="${2:-}"
EMAIL="${3:-}"

APP_USER="deploy"
APP_HOME="/home/${APP_USER}"
APP_DIR="${APP_HOME}/our-plan"
REPO="git@github.com:telagamuhamad/our-plan.git"
BRANCH="production"
PHP="8.4"
NODE_VERSION="22.23.4" # harus sama dengan .nvmrc (engine-strict)
DB_NAME="our_plan"
DB_USER="ourplan"
DB_CRED_FILE="/root/.ourplan-db.cnf"

die() { echo "ERROR: $*" >&2; exit 1; }
step() { echo; echo "==> $*"; }
as_app() { sudo -u "${APP_USER}" -H bash -lc "$*"; }

[[ $EUID -eq 0 ]] || die "Jalankan sebagai root."
[[ -n "$STAGE" && -n "$DOMAIN" ]] || die "Pemakaian: bash setup-server.sh <system|app|ssl> <domain> [email]"

stage_system() {
  export DEBIAN_FRONTEND=noninteractive
  # Tunggu (maks 10 menit) kalau apt sedang dipakai unattended-upgrades.
  echo 'DPkg::Lock::Timeout "600";' > /etc/apt/apt.conf.d/99lock-timeout

  step "Update sistem & paket dasar"
  apt-get update
  apt-get -y upgrade
  apt-get install -y software-properties-common ca-certificates curl git unzip xz-utils \
    ufw nginx mysql-server supervisor certbot python3-certbot-nginx

  step "Swap 2 GB (membantu npm build di RAM 2 GB)"
  if ! swapon --show | grep -q /swapfile; then
    fallocate -l 2G /swapfile
    chmod 600 /swapfile
    mkswap /swapfile
    swapon /swapfile
    grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
  fi

  step "Firewall: hanya SSH, HTTP, HTTPS"
  ufw allow OpenSSH
  ufw allow 'Nginx Full'
  ufw --force enable

  step "PHP ${PHP}"
  add-apt-repository -y ppa:ondrej/php
  apt-get update
  apt-get install -y php${PHP}-fpm php${PHP}-cli php${PHP}-mysql php${PHP}-mbstring php${PHP}-xml \
    php${PHP}-curl php${PHP}-zip php${PHP}-gd php${PHP}-intl php${PHP}-bcmath php${PHP}-gmp \
    php${PHP}-sqlite3 php${PHP}-opcache
  php -v

  step "Composer (checksum diverifikasi)"
  if ! command -v composer >/dev/null; then
    EXPECTED="$(curl -fsSL https://composer.github.io/installer.sig)"
    curl -fsSL -o /tmp/composer-setup.php https://getcomposer.org/installer
    echo "${EXPECTED}  /tmp/composer-setup.php" | sha384sum -c - # installer.sig berisi SHA-384
    php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
    rm /tmp/composer-setup.php
  fi

  step "Node ${NODE_VERSION} (checksum diverifikasi)"
  if [[ "$(node -v 2>/dev/null || true)" != "v${NODE_VERSION}" ]]; then
    TARBALL="node-v${NODE_VERSION}-linux-x64.tar.xz"
    cd /tmp
    curl -fsSLO "https://nodejs.org/dist/v${NODE_VERSION}/${TARBALL}"
    curl -fsSLO "https://nodejs.org/dist/v${NODE_VERSION}/SHASUMS256.txt"
    grep " ${TARBALL}\$" SHASUMS256.txt | sha256sum -c -
    tar -xJf "${TARBALL}" -C /usr/local --strip-components=1
    rm -f "${TARBALL}" SHASUMS256.txt
    cd - >/dev/null
  fi
  node -v

  step "User ${APP_USER}"
  if ! id "${APP_USER}" >/dev/null 2>&1; then
    adduser --disabled-password --gecos "" "${APP_USER}"
  fi
  chmod 711 "${APP_HOME}" # Nginx perlu bisa masuk ke folder public

  step "MySQL: database & user (hanya bisa diakses dari localhost)"
  if [[ ! -f "${DB_CRED_FILE}" ]]; then
    DB_PASS="$(openssl rand -base64 30 | tr -dc 'A-Za-z0-9' | head -c 32)"
    mysql <<SQL
CREATE DATABASE IF NOT EXISTS ${DB_NAME} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON ${DB_NAME}.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
SQL
    umask 077
    printf '[client]\nuser=%s\npassword=%s\n' "${DB_USER}" "${DB_PASS}" > "${DB_CRED_FILE}"
    umask 022
  fi
  grep -q '^bind-address' /etc/mysql/mysql.conf.d/mysqld.cnf \
    || echo 'bind-address = 127.0.0.1' >> /etc/mysql/mysql.conf.d/mysqld.cnf
  systemctl restart mysql

  step "PHP-FPM pool khusus (berjalan sebagai ${APP_USER})"
  cat > /etc/php/${PHP}/fpm/pool.d/ourplan.conf <<EOF
[ourplan]
user = ${APP_USER}
group = ${APP_USER}
listen = /run/php/ourplan.sock
listen.owner = www-data
listen.group = www-data
pm = dynamic
pm.max_children = 10
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 4
php_admin_value[upload_max_filesize] = 25M
php_admin_value[post_max_size] = 30M
php_admin_value[memory_limit] = 256M
EOF
  systemctl restart php${PHP}-fpm

  step "Nginx"
  cat > /etc/nginx/sites-available/ourplan <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name ${DOMAIN} www.${DOMAIN};
    root ${APP_DIR}/public;
    index index.php;
    client_max_body_size 30M;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    # Service worker jangan di-cache browser, supaya update PWA cepat sampai.
    location = /sw.js {
        add_header Cache-Control "no-cache";
        try_files \$uri =404;
    }

    location /build/ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        try_files \$uri =404;
    }

    location ~ \.php\$ {
        fastcgi_pass unix:/run/php/ourplan.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
EOF
  ln -sf /etc/nginx/sites-available/ourplan /etc/nginx/sites-enabled/ourplan
  rm -f /etc/nginx/sites-enabled/default
  nginx -t
  systemctl reload nginx

  step "Queue worker (Supervisor)"
  cat > /etc/supervisor/conf.d/ourplan-worker.conf <<EOF
[program:ourplan-worker]
command=php ${APP_DIR}/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=${APP_USER}
autostart=true
autorestart=true
stopwaitsecs=3600
redirect_stderr=true
stdout_logfile=${APP_DIR}/storage/logs/worker.log
EOF
  # Worker baru dijalankan setelah tahap app (folder aplikasi belum ada).

  step "Cron: Laravel scheduler + backup database harian"
  cat > /etc/cron.d/ourplan <<EOF
* * * * * ${APP_USER} cd ${APP_DIR} && php artisan schedule:run >> /dev/null 2>&1
# Backup jam 02:00 WIB (19:00 UTC), simpan 14 hari terakhir
0 19 * * * root mkdir -p /root/backups && mysqldump --defaults-extra-file=${DB_CRED_FILE} --single-transaction ${DB_NAME} | gzip > /root/backups/${DB_NAME}-\$(date +\%F).sql.gz && find /root/backups -name '*.sql.gz' -mtime +14 -delete
EOF
  chmod 644 /etc/cron.d/ourplan

  step "Kunci SSH untuk user ${APP_USER}"
  as_app 'mkdir -p ~/.ssh && chmod 700 ~/.ssh'
  # a) Deploy key: VPS -> GitHub (baca repo)
  [[ -f "${APP_HOME}/.ssh/github_deploy" ]] \
    || as_app 'ssh-keygen -t ed25519 -N "" -C "ourplan-vps-deploy-key" -f ~/.ssh/github_deploy'
  as_app 'cat > ~/.ssh/config <<CFG
Host github.com
  IdentityFile ~/.ssh/github_deploy
  IdentitiesOnly yes
CFG
chmod 600 ~/.ssh/config
ssh-keyscan -t ed25519 github.com >> ~/.ssh/known_hosts 2>/dev/null'
  # b) Kunci GitHub Actions: GitHub -> VPS (SSH masuk untuk deploy)
  if [[ ! -f "${APP_HOME}/.ssh/actions_deploy" ]]; then
    as_app 'ssh-keygen -t ed25519 -N "" -C "github-actions" -f ~/.ssh/actions_deploy
cat ~/.ssh/actions_deploy.pub >> ~/.ssh/authorized_keys
chmod 600 ~/.ssh/authorized_keys'
  fi

  cat <<EOF

=====================================================================
Tahap system selesai.

LANGKAH MANUAL SEBELUM TAHAP APP:
1) GitHub repo > Settings > Deploy keys > Add deploy key
   Title: ourplan-vps   (JANGAN centang "Allow write access")
   Key:
$(cat "${APP_HOME}/.ssh/github_deploy.pub")

2) Lalu jalankan:  bash setup-server.sh app ${DOMAIN}
=====================================================================
EOF
}

set_env() { # set_env KEY VALUE  -> ganti atau tambah baris di .env
  local key="$1" val="$2" file="${APP_DIR}/.env"
  if grep -qE "^#? ?${key}=" "$file"; then
    sed -i -E "s|^#? ?${key}=.*|${key}=${val}|" "$file"
  else
    echo "${key}=${val}" >> "$file"
  fi
  chown "${APP_USER}:${APP_USER}" "$file"
}

stage_app() {
  [[ -f "${DB_CRED_FILE}" ]] || die "Jalankan tahap system dulu."

  step "Clone repo (branch ${BRANCH})"
  if [[ ! -d "${APP_DIR}/.git" ]]; then
    as_app "git clone -b ${BRANCH} ${REPO} ${APP_DIR}"
  fi

  step ".env produksi"
  if [[ ! -f "${APP_DIR}/.env" ]]; then
    as_app "cp ${APP_DIR}/.env.example ${APP_DIR}/.env && chmod 600 ${APP_DIR}/.env"
    DB_PASS="$(grep '^password=' "${DB_CRED_FILE}" | cut -d= -f2-)"
    set_env APP_NAME '"Our Plan"'
    set_env APP_ENV production
    set_env APP_DEBUG false
    set_env APP_URL "https://${DOMAIN}"
    set_env LOG_LEVEL warning
    set_env DB_DATABASE "${DB_NAME}"
    set_env DB_USERNAME "${DB_USER}"
    set_env DB_PASSWORD "${DB_PASS}"
    set_env VAPID_SUBJECT "https://${DOMAIN}"
  fi

  step "Install dependency & build"
  as_app "cd ${APP_DIR} && composer install --optimize-autoloader --no-dev --no-interaction"
  as_app "cd ${APP_DIR} && grep -q '^APP_KEY=base64' .env || php artisan key:generate --force"
  if ! grep -qE '^VAPID_PUBLIC_KEY=.+' "${APP_DIR}/.env"; then
    VAPID_OUT="$(as_app "cd ${APP_DIR} && php artisan push:vapid")"
    set_env VAPID_PUBLIC_KEY "$(echo "$VAPID_OUT" | grep '^VAPID_PUBLIC_KEY=' | cut -d= -f2-)"
    set_env VAPID_PRIVATE_KEY "$(echo "$VAPID_OUT" | grep '^VAPID_PRIVATE_KEY=' | cut -d= -f2-)"
  fi
  as_app "cd ${APP_DIR} && npm ci && npm run build"

  step "Migrasi & cache"
  as_app "cd ${APP_DIR} && php artisan migrate --force"
  as_app "cd ${APP_DIR} && php artisan storage:link || true"
  as_app "cd ${APP_DIR} && php artisan config:cache && php artisan route:cache && php artisan view:cache"
  chmod -R 775 "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"

  step "Jalankan queue worker"
  supervisorctl reread
  supervisorctl update
  supervisorctl restart ourplan-worker || supervisorctl start ourplan-worker

  cat <<EOF

=====================================================================
Tahap app selesai. Aplikasi sudah jalan di http://${DOMAIN} (belum HTTPS).

YANG MASIH PERLU DIISI MANUAL di ${APP_DIR}/.env:
  - MAIL_* (SMTP, misalnya Brevo/Resend), MAIL_FROM_ADDRESS
  - QUESTION_GENERATOR_PROVIDER + API key AI (key BARU, yang lama sudah bocor)
  - SENTRY_LARAVEL_DSN (opsional)
Setelah edit .env:  sudo -u ${APP_USER} bash -c 'cd ${APP_DIR} && php artisan config:cache'
                    supervisorctl restart ourplan-worker

Lalu, setelah DNS domain mengarah ke VPS:
  bash setup-server.sh ssl ${DOMAIN} <email-kamu>
=====================================================================
EOF
}

stage_ssl() {
  [[ -n "$EMAIL" ]] || die "Pemakaian: bash setup-server.sh ssl <domain> <email>"
  step "Sertifikat HTTPS Let's Encrypt"
  certbot --nginx -d "${DOMAIN}" -d "www.${DOMAIN}" --redirect --agree-tos -m "${EMAIL}" -n
  systemctl reload nginx
  echo "HTTPS aktif: https://${DOMAIN} (perpanjangan otomatis oleh certbot.timer)"
}

case "$STAGE" in
  system) stage_system ;;
  app)    stage_app ;;
  ssl)    stage_ssl ;;
  *)      die "Tahap tidak dikenal: $STAGE (pilih system, app, atau ssl)" ;;
esac

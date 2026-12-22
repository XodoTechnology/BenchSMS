#!/usr/bin/env bash
#
# BenchSMS installer -- Debian 13 (trixie)
#
#   ./install.sh                 interactive: asks bare-metal vs docker
#   ./install.sh --bare          Apache + PHP-FPM/mod_php, no containers
#   ./install.sh --docker        Docker Compose stack
#   ./install.sh --bare --port 8085 --domain sms.example.com --password 'secret'
#
set -euo pipefail

# ---------- args ----------
MODE=""
PORT=8085
DOMAIN=""
PASSWORD=""
ASSUME_YES=0

while [[ $# -gt 0 ]]; do
  case "$1" in
    --bare)   MODE=bare; shift ;;
    --docker) MODE=docker; shift ;;
    --port)   PORT="$2"; shift 2 ;;
    --domain) DOMAIN="$2"; shift 2 ;;
    --password) PASSWORD="$2"; shift 2 ;;
    -y|--yes) ASSUME_YES=1; shift ;;
    -h|--help) sed -n '2,10p' "$0"; exit 0 ;;
    *) echo "unknown arg: $1" >&2; exit 1 ;;
  esac
done

say()  { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
ok()   { printf '\033[1;32m  ok\033[0m %s\n' "$*"; }
die()  { printf '\033[1;31mERROR:\033[0m %s\n' "$*" >&2; exit 1; }
ask()  { # ask VAR "prompt" "default"
  local var="$1" prompt="$2" def="${3:-}"
  if [[ $ASSUME_YES -eq 1 ]]; then eval "$var=\"$def\""; return; fi
  local reply
  read -r -p "$prompt${def:+ [$def]}: " reply
  eval "$var=\"${reply:-$def}\""
}
# .env values are single-quoted (bare) or bare (compose) -- quotes,
# backslashes and whitespace would corrupt the file.
check_password() {
  case "$PASSWORD" in
    *"'"*|*'"'*|*'\'*|*[[:space:]]*)
      die "password may not contain quotes, backslashes or whitespace" ;;
  esac
}

[[ $EUID -eq 0 ]] || die "run as root (sudo ./install.sh)"
[[ -f composer.json ]] || die "run this from the BenchSMS repo root"

if [[ -z "$MODE" ]]; then
  echo "Install mode:"
  echo "  1) bare-metal  -- Apache + PHP on this host"
  echo "  2) docker      -- Docker Compose stack"
  read -r -p "choice [1]: " c
  MODE=$([[ "${c:-1}" == "2" ]] && echo docker || echo bare)
fi

# =====================================================================
# BARE METAL
# =====================================================================
install_bare() {
  say "Bare-metal install on $(. /etc/os-release && echo "$PRETTY_NAME")"
  [[ "$(. /etc/os-release && echo "$VERSION_CODENAME")" == "trixie" ]] \
    && ok "Debian 13 detected" || say "warning: not Debian 13 -- continuing anyway"

  say "Installing packages"
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -qq
  apt-get install -y -qq apache2 cron git unzip curl \
    php8.4 php8.4-cli php8.4-sqlite3 php8.4-curl php8.4-mbstring \
    php8.4-intl php8.4-xml php8.4-zip libapache2-mod-php8.4 composer

  DEST=/var/www/benchsms
  say "Deploying code to $DEST"
  mkdir -p "$DEST"
  tar --exclude=./vendor --exclude=./.git \
      --exclude='./writable/cache/*' --exclude='./writable/logs/*' \
      --exclude='./writable/session/*' --exclude='./writable/uploads/*' \
      --exclude=./.env -cf - . | tar -xf - -C "$DEST"

  say "Composer install"
  cd "$DEST"
  composer install --no-dev --optimize-autoloader --no-interaction --quiet

  ask PASSWORD "Admin UI password" "$(openssl rand -hex 8)"
  check_password
  ask DOMAIN "Public hostname or IP (for app.baseURL)" "$(hostname -I | awk '{print $1}')"
  ask PORT "HTTP port" "$PORT"
  BASEURL="http://${DOMAIN}:${PORT}/"

  say "Writing .env"
  cat > .env <<EOF
CI_ENVIRONMENT = production
app.baseURL = '$BASEURL'
app_baseURL = '$BASEURL'
ADMIN_PASSWORD = '$PASSWORD'
EOF
  chown root:www-data .env && chmod 640 .env
  ok "admin password: $PASSWORD  (shown once -- save it)"

  say "Apache vhost on port $PORT"
  cat > /etc/apache2/sites-available/benchsms.conf <<EOF
<VirtualHost *:$PORT>
    ServerName $DOMAIN
    DocumentRoot $DEST/public
    <Directory $DEST/public>
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog \${APACHE_LOG_DIR}/benchsms-error.log
    CustomLog \${APACHE_LOG_DIR}/benchsms-access.log combined
</VirtualHost>
EOF
  a2enmod rewrite headers >/dev/null
  a2ensite benchsms >/dev/null
  # Don't let the default :80 vhost shadow us on port 80 installs
  [[ "$PORT" == "80" ]] && a2dissite 000-default >/dev/null 2>&1 || true
  apache2ctl configtest -q && systemctl reload apache2 || systemctl restart apache2
  ok "apache listening on :$PORT"

  say "Permissions + writable dirs"
  chown -R www-data:www-data "$DEST/writable"
  chmod -R 775 "$DEST/writable"
  mkdir -p writable/uploads/mms

  say "Database migrations"
  sudo -u www-data php spark migrate --all

  say "Webhook retry cron"
  cat > /etc/cron.d/benchsms <<EOF
* * * * * www-data cd $DEST && php spark benchsms:deliver >> $DEST/writable/logs/deliver.log 2>&1
EOF
  chmod 0644 /etc/cron.d/benchsms
  systemctl enable --now cron >/dev/null 2>&1 || true
  ok "cron installed"

  cat <<EOF

  ------------------------------------------------------------------
  BenchSMS is up:  http://$DOMAIN:$PORT/
  Admin login:     the password you just set

  Next steps:
    1. Log in → Settings → create an API key
    2. Settings → Generate pairing code
    3. Install BenchSMS.App on the Android phone, enter:
         server  = http://$DOMAIN:$PORT  (use https:// behind TLS)
         code    = the pairing code
    4. Settings → add webhook: https://<techbench>/api/webhooks/sms/<token>

  TechBench → SMS settings → provider "Generic HTTP":
    endpoint = http://$DOMAIN:$PORT/api/v1/messages
    auth hdr = Bearer <api key>
  ------------------------------------------------------------------
EOF
}

# =====================================================================
# DOCKER
# =====================================================================
install_docker() {
  say "Docker install"
  if ! command -v docker >/dev/null; then
    export DEBIAN_FRONTEND=noninteractive
    apt-get update -qq
    apt-get install -y -qq docker.io docker-compose-v2
    systemctl enable --now docker
  fi
  ok "docker $(docker --version | awk '{print $3}' | tr -d ',')"

  ask PASSWORD "Admin UI password" "$(openssl rand -hex 8)"
  check_password
  ask DOMAIN "Public hostname or IP" "$(hostname -I | awk '{print $1}')"
  cat > .env <<EOF
ADMIN_PASSWORD = $PASSWORD
APP_BASEURL = http://$DOMAIN:$PORT/
EOF
  chmod 600 .env

  say "Building + starting containers"
  docker compose up -d --build
  ok "running on http://$DOMAIN:$PORT/  (admin password: $PASSWORD)"
  echo "Logs: docker compose logs -f benchsms"
}

case "$MODE" in
  bare)   install_bare ;;
  docker) install_docker ;;
esac

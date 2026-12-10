#!/usr/bin/env bash
#
# FreeNetly control panel — one-click installer
#
# Installs dependencies, prepares the database, records the Apache + Nginx
# hybrid stack and builds the panel. There is nothing to choose afterwards:
# every site runs Nginx in front and Apache behind it.
#
set -euo pipefail

cd "$(dirname "$0")"

PORT="${PORT:-8000}"
HOST="${HOST:-127.0.0.1}"
PROD=0

usage() {
    cat <<'EOF'
FreeNetly one-click installer

Usage: ./install.sh [options]

  --prod      Install PHP dependencies without dev packages
  -h, --help  Show this help

Environment: PORT (default 8000), HOST (default 127.0.0.1),
             PANEL_ADMIN_PASSWORD (default: one is generated and printed)

The Apache + Nginx hybrid stack is installed automatically.
The setup is fresh: it adds no websites, databases, mailboxes or demo accounts.
EOF
}

for arg in "$@"; do
    case "$arg" in
        --prod)
            PROD=1
            ;;
        -h | --help)
            usage
            exit 0
            ;;
        *)
            printf 'Unknown option: %s\n\n' "$arg"
            usage
            exit 1
            ;;
    esac
done

step() { printf '\n\033[1;34m==>\033[0m %s\n' "$1"; }
fail() {
    printf '\n\033[1;31mERROR:\033[0m %s\n' "$1" >&2
    exit 1
}

step "Checking prerequisites"
command -v php >/dev/null 2>&1 || fail "PHP 8.3+ is required, but 'php' is not on PATH."
php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' ||
    fail "PHP 8.3+ is required, found $(php -r 'echo PHP_VERSION;')."
command -v composer >/dev/null 2>&1 ||
    fail "Composer is required: https://getcomposer.org/download/"
command -v npm >/dev/null 2>&1 ||
    fail "Node.js and npm are required to build the panel: https://nodejs.org/"
printf 'PHP %s, Composer and npm found.\n' "$(php -r 'echo PHP_VERSION;')"

step "Installing PHP dependencies"
if [ "$PROD" -eq 1 ]; then
    composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader
else
    composer install --no-interaction --prefer-dist
fi

step "Preparing the environment"
if [ ! -f .env ]; then
    cp .env.example .env
    printf 'Created .env from .env.example.\n'
fi

if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force
fi

if grep -q '^DB_CONNECTION=sqlite' .env; then
    mkdir -p database
    [ -f database/database.sqlite ] || : >database/database.sqlite
fi

chmod -R u+rwX storage bootstrap/cache 2>/dev/null || true

step "Creating the database schema"
php artisan migrate --force

step "Creating the first administrator"
SERVER_USER="$(id -un)"
ADMIN_PASSWORD="${PANEL_ADMIN_PASSWORD:-$(php -r 'echo bin2hex(random_bytes(9));')}"
php artisan panel:admin --username="$SERVER_USER" --password="$ADMIN_PASSWORD" --no-interaction

step "Installing the Apache + Nginx hybrid stack"
php artisan panel:install --no-interaction

if [ "$(id -u)" -ne 0 ]; then
    printf 'Not root: packages, web server files and reloads were recorded as pending.\n'
    printf 'Run this script with sudo to apply them, or approve the commands as an administrator.\n'
fi

step "Installing the host task worker"
if [ "$(id -u)" -eq 0 ]; then
    php artisan panel:host-worker --no-interaction ||
        printf 'The worker was not installed. Run: php artisan panel:host-worker\n'
else
    printf 'Run this as root to let queued host work run every minute:\n'
    printf '  php artisan panel:host-worker\n'
fi

step "Building the frontend"
if [ -f package-lock.json ]; then
    npm ci --no-audit --no-fund
else
    npm install --no-audit --no-fund
fi
npm run build

step "Clearing stale caches"
php artisan optimize:clear >/dev/null

TOKEN="$(php artisan panel:installer-token --no-interaction 2>/dev/null | head -n 1 || true)"

printf '\n\033[1;32mFreeNetly is ready.\033[0m\n'
printf 'Apache + Nginx hybrid installed. Open http://%s:%s/login\n' "$HOST" "$PORT"
printf 'Sign in as %s with the password printed above.\n' "$SERVER_USER"
printf 'Installer token (for remote access): %s\n' "$TOKEN"
printf 'Press Ctrl+C to stop the server.\n\n'

exec php artisan serve --host="$HOST" --port="$PORT"

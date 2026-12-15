#!/usr/bin/env bash
#
# Remove the FreeNetly panel.
#
#   sudo ./uninstall.sh           Remove the panel. Websites and databases stay.
#   sudo ./uninstall.sh --purge   Also remove the panel files, the panel
#                                 database and the saved credentials.
#
# Websites, their files, their databases and phpMyAdmin are always kept.
#
set -euo pipefail

PANEL_DIR="/var/www/freenetly-panel"
PANEL_DB="freenetly_panel"
PANEL_DB_USER="freenetly_panel"
MAIL_DB_USER="freenetly_mail"
CREDENTIALS_FILE="/root/freenetly-panel-credentials.txt"
PURGE=0

for argument in "$@"; do
    case "$argument" in
        --purge) PURGE=1 ;;
        -h|--help)
            sed -n '2,12p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'
            exit 0
            ;;
        *) echo "Unknown option: $argument" >&2; exit 1 ;;
    esac
done

[ "$(id -u)" -eq 0 ] || { echo "Run this script as root: sudo ./uninstall.sh" >&2; exit 1; }

log() { printf '\n\033[1;34m==>\033[0m %s\n' "$*"; }

log "Remove the Apache configuration"
a2dissite freenetly-panel >/dev/null 2>&1 || true
rm -f /etc/apache2/sites-available/freenetly-panel.conf

for port in 2082 2083 2086 2087 8080 8443; do
    sed -i "/^Listen[[:space:]]\+$port$/d" /etc/apache2/ports.conf
done

# Also remove the custom ports that this panel used.
if [ -f "$PANEL_DIR/.env" ]; then
    for key in PANEL_PORT PANEL_ADMIN_PORT PANEL_HTTP_PORT PANEL_ADMIN_HTTP_PORT; do
        port=$(sed -n "s/^$key=//p" "$PANEL_DIR/.env" | head -1 | tr -dc '0-9')
        if [ -n "$port" ]; then
            sed -i "/^Listen[[:space:]]\+$port$/d" /etc/apache2/ports.conf
        fi
    done
fi

log "Remove the panel PHP-FPM pool"
for pool in /etc/php/*/fpm/pool.d/freenetly-panel.conf; do
    [ -f "$pool" ] || continue
    version=$(basename "$(dirname "$(dirname "$(dirname "$pool")")")")
    rm -f "$pool"
    systemctl restart "php$version-fpm" >/dev/null 2>&1 || true
done

log "Remove the helper, the sudo rule and the cron jobs"
rm -f /usr/local/sbin/freenetly-helper
rm -f /etc/sudoers.d/freenetly-panel
rm -rf /usr/local/share/freenetly
rm -f /etc/cron.d/freenetly-backup
rm -f /etc/cron.d/freenetly-schedule

log "Remove the queue worker, the log rule and the panel jail"
systemctl disable --now freenetly-queue >/dev/null 2>&1 || true
rm -f /etc/systemd/system/freenetly-queue.service
systemctl daemon-reload >/dev/null 2>&1 || true
rm -f /etc/logrotate.d/freenetly-panel
rm -f /etc/fail2ban/jail.d/freenetly.local /etc/fail2ban/filter.d/freenetly-panel.conf
systemctl restart fail2ban >/dev/null 2>&1 || true

# phpMyAdmin stays. Put its own Apache config back and drop the panel sign-on.
rm -f /etc/phpmyadmin/conf.d/90-freenetly.php
rm -f /etc/php/*/apache2/conf.d/99-freenetly.ini
if command -v a2enconf >/dev/null 2>&1 && [ -f /etc/phpmyadmin/apache.conf ]; then
    a2enconf phpmyadmin >/dev/null 2>&1 || true
fi

apache2ctl configtest >/dev/null 2>&1 && systemctl reload apache2 || true

if [ "$PURGE" -eq 1 ]; then
    log "Purge the panel files and the panel database"
    rm -rf "$PANEL_DIR"
    rm -f "$CREDENTIALS_FILE"

    if command -v mariadb >/dev/null 2>&1 && mariadb -e 'SELECT 1' >/dev/null 2>&1; then
        mariadb <<SQL
DROP DATABASE IF EXISTS \`$PANEL_DB\`;
DROP USER IF EXISTS '$PANEL_DB_USER'@'localhost';
DROP USER IF EXISTS '$MAIL_DB_USER'@'localhost';
FLUSH PRIVILEGES;
SQL
    fi
fi

log "Done"
cat <<EOF

  The FreeNetly panel is removed.

  Kept on purpose:
    - website files in /var/www
    - their databases
    - phpMyAdmin
    - backups in /var/backups/freenetly

  The sites no longer have Apache vhosts. Add them again from a new install
  or set them up by hand.

EOF

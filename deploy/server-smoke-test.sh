#!/usr/bin/env bash
#
# Real-server smoke test for FreeNetly. Run this on the server as root after
# install.sh:
#
#   sudo bash deploy/server-smoke-test.sh
#
# It checks the installed services, the ports, the configuration and the
# panel. It changes nothing.
set -u

PASS=0
FAIL=0

ok() {
    PASS=$((PASS + 1))
    printf '  ok   %s\n' "$1"
}

bad() {
    FAIL=$((FAIL + 1))
    printf '  FAIL %s%s\n' "$1" "${2:+: $2}"
}

check_service() {
    local name="$1"
    if systemctl is-active --quiet "$name" 2>/dev/null; then
        ok "service $name is active"
    else
        bad "service $name is not active" "systemctl status $name"
    fi
}

check_port() {
    local port="$1"
    local label="$2"
    if ss -ltn 2>/dev/null | grep -Eq "[:.]$port[[:space:]]"; then
        ok "$label listens on port $port"
    else
        bad "$label does not listen on port $port"
    fi
}

check_command() {
    local command="$1"
    if command -v "$command" >/dev/null 2>&1; then
        ok "command $command is present"
    else
        bad "command $command is missing"
    fi
}

echo "FreeNetly server smoke test"
echo

echo "Services"
for service in apache2 mariadb bind9 postfix dovecot vsftpd freenetly-queue; do
    check_service "$service"
done

echo
echo "Ports"
check_port 80 "Apache HTTP"
check_port 443 "Apache HTTPS"
check_port 3306 "MariaDB"
check_port 53 "BIND DNS"
check_port 25 "Postfix SMTP"
check_port 587 "Postfix submission"
check_port 993 "Dovecot IMAPS"
check_port 995 "Dovecot POP3S"
check_port 21 "vsftpd FTP"

echo
echo "Commands and configuration"
for command in apache2ctl mysql named-checkzone postqueue doveadm fail2ban-client rclone rspamc clamscan; do
    if command -v "$command" >/dev/null 2>&1; then
        ok "command $command is present"
    else
        printf '  note command %s is not installed\n' "$command"
    fi
done

if apache2ctl configtest >/dev/null 2>&1; then
    ok "Apache configuration is valid"
else
    bad "Apache configuration has an error" "run apache2ctl configtest"
fi

if named-checkconf >/dev/null 2>&1; then
    ok "BIND configuration is valid"
else
    bad "BIND configuration has an error" "run named-checkconf"
fi

if mysqladmin ping >/dev/null 2>&1; then
    ok "MariaDB answers"
else
    bad "MariaDB does not answer" "run mysqladmin ping"
fi

if postfix status >/dev/null 2>&1; then
    ok "Postfix answers"
else
    bad "Postfix does not answer" "run postfix status"
fi

echo
echo "Helper and panel"
HELPER="/usr/local/sbin/freenetly-helper"
if [ -x "$HELPER" ]; then
    ok "helper is installed and executable"
else
    bad "helper is missing at $HELPER"
fi

for dir in /etc/freenetly/site-extra /etc/freenetly/site-waf /etc/freenetly/mail-protection /etc/freenetly/autoresponders /var/backups/freenetly; do
    if [ -d "$dir" ]; then
        ok "folder $dir exists"
    else
        bad "folder $dir is missing" "run install.sh again"
    fi
done

if [ -f /var/www/freenetly-panel/artisan ]; then
    ok "panel files are in place"
else
    bad "panel files are missing" "expected /var/www/freenetly-panel/artisan"
fi

if [ -r /var/www/freenetly-panel/.env ]; then
    if grep -q '^APP_KEY=base64:' /var/www/freenetly-panel/.env; then
        ok "panel application key is set"
    else
        bad "panel application key is missing"
    fi
else
    bad "panel .env file is not readable"
fi

echo
echo "Panel HTTP answer"
if curl -ksS --max-time 5 -o /dev/null -w '%{http_code}' "https://127.0.0.1:2087/login" 2>/dev/null | grep -qE '^[234][0-9][0-9]$'; then
    ok "admin panel answers on port 2087"
else
    bad "admin panel does not answer on port 2087"
fi

if curl -ksS --max-time 5 -o /dev/null -w '%{http_code}' "https://127.0.0.1:2083/login" 2>/dev/null | grep -qE '^[234][0-9][0-9]$'; then
    ok "user panel answers on port 2083"
else
    bad "user panel does not answer on port 2083"
fi

PANEL_DIR="/var/www/freenetly-panel"

env_value() {
    grep -m1 "^$1=" "$PANEL_DIR/.env" 2>/dev/null | cut -d= -f2- | tr -d '"'
}

echo
echo "Panel settings"

if [ "$(env_value APP_DEBUG)" = "false" ]; then
    ok "APP_DEBUG is false"
else
    bad "APP_DEBUG is not false"
fi

if [ "$(env_value SESSION_SECURE_COOKIE)" = "true" ]; then
    ok "panel cookies use HTTPS only"
else
    bad "SESSION_SECURE_COOKIE is not true"
fi

MAILER="$(env_value MAIL_MAILER)"
if [ -n "$MAILER" ] && [ "$MAILER" != "log" ]; then
    ok "panel mail uses $MAILER"
else
    bad "panel mail is not set for sending" "set MAIL_MAILER in .env and run install.sh again"
fi

if [ -n "$(env_value PANEL_LICENSE_REQUIRED)" ]; then
    ok "license setting is in .env"
else
    bad "PANEL_LICENSE_REQUIRED is missing" "run install.sh again"
fi

if [ -n "$(env_value PANEL_TRIAL_DAYS)" ]; then
    ok "trial setting is in .env"
else
    bad "PANEL_TRIAL_DAYS is missing" "run install.sh again"
fi

DB_NAME="$(env_value DB_DATABASE)"
if command -v mysql >/dev/null 2>&1 && [ -n "$DB_NAME" ]; then
    if mysql -N -e "SHOW COLUMNS FROM \`$DB_NAME\`.users LIKE 'username'" 2>/dev/null | grep -q '^username'; then
        ok "panel database has the username column"
    else
        bad "panel database has no username column" "run php artisan migrate --force"
    fi

    if mysql -N -e "SHOW COLUMNS FROM \`$DB_NAME\`.hosting_packages LIKE 'backups'" 2>/dev/null | grep -q '^backups'; then
        ok "panel database has the package backup limit"
    else
        bad "panel database has no backups column" "run php artisan migrate --force"
    fi

    WEBMAIL_URL="$(mysql -N -e "SELECT value FROM \`$DB_NAME\`.panel_settings WHERE \`key\`='webmail_url'" 2>/dev/null | head -n1)"
    if [ -n "$WEBMAIL_URL" ]; then
        ok "webmail address is saved in the panel"
    else
        printf '  note the webmail address is not saved yet (set it on the Mail delivery page)\n'
    fi
else
    bad "cannot read the panel database name from .env"
fi

if grep -q 'class freenetly_autologin' /etc/freenetly/webmail-autologin.php 2>/dev/null; then
    ok "webmail sign-on plugin file is present"
else
    bad "webmail sign-on plugin file is missing" "run webmail:install again from the Mail delivery page"
fi

WEBMAIL_PLUGIN=""
for candidate in /etc/roundcube/config.inc.php /var/lib/roundcube/config/config.inc.php /usr/share/roundcube/config/config.inc.php; do
    if [ -f "$candidate" ] && grep -q 'freenetly_autologin' "$candidate"; then
        WEBMAIL_PLUGIN="$candidate"
        break
    fi
done

if [ -n "$WEBMAIL_PLUGIN" ]; then
    ok "Roundcube loads the FreeNetly sign-on plugin"
else
    bad "Roundcube does not load the FreeNetly sign-on plugin" "run webmail:install again from the Mail delivery page"
fi

if grep -q 'SetHandler' /etc/apache2/conf-enabled/freenetly-webmail.conf 2>/dev/null; then
    ok "webmail has the PHP handler"
else
    bad "webmail has no PHP handler" "run webmail:install again from the Mail delivery page"
fi

WEBMAIL_JAR="$(mktemp /tmp/freenetly-webmail-check-XXXXXX)"
WEBMAIL_CODE="$(curl -sS --max-time 8 -o "$WEBMAIL_JAR" -w '%{http_code}' http://127.0.0.1/webmail/ 2>/dev/null || true)"
if grep -q '<?php' "$WEBMAIL_JAR" 2>/dev/null; then
    bad "webmail sends PHP source code to the browser" "run webmail:install again and reload Apache"
elif [ "$WEBMAIL_CODE" = "200" ]; then
    ok "webmail serves its login page"
else
    bad "webmail did not answer with a page (HTTP ${WEBMAIL_CODE:-none})" "check /var/log/apache2/error.log"
fi
rm -f "$WEBMAIL_JAR"

echo
printf '%d passed, %d failed\n' "$PASS" "$FAIL"
[ "$FAIL" -eq 0 ]

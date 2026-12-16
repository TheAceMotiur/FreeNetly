#!/usr/bin/env bash
#
# Quick checks for the privileged helper. They test the argument checks, the
# refusals and a few read-only actions. Root is not needed, because a refused
# action changes nothing.
#
# Run: bash tests/helper/helper_test.sh
#
set -uo pipefail

HELPER="${HELPER:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)/deploy/freenetly-helper}"
PASS=0
FAIL=0

ok() {
    PASS=$((PASS + 1))
    printf '  ok   %s\n' "$1"
}

bad() {
    FAIL=$((FAIL + 1))
    printf '  FAIL %s: %s\n' "$1" "${2:-}"
}

# Expect a refusal: exit code is not 0.
refused() {
    local name="$1"
    shift

    local output
    if output=$(bash "$HELPER" "$@" 2>&1); then
        bad "$name" "the helper accepted it: $output"
    else
        ok "$name"
    fi
}

# Expect success and a text in the output.
works() {
    local name="$1"
    local needle="$2"
    shift 2

    local output
    if ! output=$(bash "$HELPER" "$@" 2>&1); then
        bad "$name" "the helper refused: $output"
    elif [ -n "$needle" ] && [[ "$output" != *$needle* ]]; then
        bad "$name" "unexpected output: $output"
    else
        ok "$name"
    fi
}

echo "Helper: $HELPER"

echo "Unknown and missing arguments"
refused "unknown action" no:such:action
refused "bad server username" auth:verify "bad name"
refused "shell in server username" auth:verify "root;id"
refused "missing domain" site:create
refused "bad domain" site:create "not a domain" 8.3
refused "bad PHP version" site:create example.com "8.3; rm -rf /"
refused "bad site delete mode" site:delete example.com wipe
refused "bad PHP extension mode" site:php-config example.com 8.3 256 120 64 8 take_all
refused "bad PHP extension name" site:php-config example.com 8.3 256 120 64 8 custom "mysqli;id"
refused "dangerous PHP extension" site:php-config example.com 8.3 256 120 64 8 custom "pcntl"
refused "bad memory in PHP selector" site:php-config example.com 8.3 1 120 64 8 default

echo "Backup names"
refused "path in backup name" backup:verify ../../etc/passwd
refused "shell in backup name" backup:verify "x.tar.gz; id"
refused "backup extract without path" backup:extract x.tar.gz
refused "backup extract outside the site" backup:extract x.tar.gz ../etc/passwd
refused "backup database without name" backup:restore-db x.tar.gz
refused "bad server restore name" backup:restore ../../etc/passwd server

echo "Database actions"
refused "bad database name" db:copy "bad name" other
refused "same database twice" db:copy shop shop
refused "bad database dump name" db:restore ../../x.sql shop
refused "bad quota limit" quota:apply example.com 1
refused "quota limit too large" quota:apply example.com 99999999

echo "Certificate actions"
refused "certificate outside the panel folder" panel:cert-install /etc/passwd /etc/passwd
refused "key outside the panel folder" panel:cert-install /tmp/a.pem /etc/passwd
works "site certificate list is JSON" '[' cert:expiry

echo "Releases and restore test"
refused "path in release name" panel:rollback "../../etc/passwd"
refused "shell in release name" panel:rollback "panel-before-update-20261213-101010.tar.gz; id"
refused "path in restore test name" backup:drill "../../etc/passwd"
refused "restore test without a name" backup:drill

echo "Read-only actions"
works "quota status is JSON" '"fstype"' quota:status
works "apache configuration check" 'Syntax OK' apache:check
works "certificate status is JSON" '"present"' panel:cert-status
refused "log line count too large" site:logs example.com access 99999

echo "Firewall guard"
refused "panel port is kept" firewall:delete 2083/tcp
refused "SSH port is kept" firewall:delete 22/tcp
refused "bad port" firewall:delete "80; id"

echo "Mail"
refused "bad DKIM domain" mail:dkim "bad domain"
refused "bad mail protection domain" mail:protection "bad domain"
refused "bad autoresponder address" mail:autoresponder "not-an-email" on
refused "bad autoresponder mode" mail:autoresponder "info@example.com" maybe
refused "bad web attack filter mode" site:waf example.com maybe
refused "bad scan domain" site:scan "bad domain"
refused "bad webmail host" webmail:install "bad host"
refused "bad mailbox size name" mail:size other.com "../etc"
refused "bad database size name" db:size "bad name"
refused "bad database sizes name" db:sizes "bad name"
works "empty database sizes list is JSON" '{}' db:sizes
works "missing mailbox size is zero" '0' mail:size other.com nosuchbox
refused "bad site rule" site:extras "bad domain"
refused "bad FTP name for a password" ftp:passwd "ftp_bad; id"
refused "bad FTP connection id" ftp:disconnect "12; id"
refused "missing FTP connection id" ftp:disconnect
works "FTP connection list answers" '' ftp:connections
refused "bad subdomain" subdomain:add "not a domain" example.com blog
refused "bad subdomain folder" subdomain:add blog.example.com example.com "../etc"
refused "bad network host" network:ping "bad host; id"
refused "bad dnssec zone" dns:dnssec-enable "not a domain"
refused "bad subdomain secure folder" subdomain:secure blog.example.com example.com "../etc" owner@example.com
refused "bad git repository" git:pull example.com "https://evil.test/owner/repo.git" main public_html
refused "bad git branch" git:pull example.com "git@github.com:owner/repo.git" "-x" public_html
refused "bad git folder" git:pull example.com "git@github.com:owner/repo.git" main "../etc"
refused "bad site check domain" site:check "not a domain"
refused "bad cron run user" cron:run 1 root id
refused "bad deploy key domain" git:key "not a domain"

printf '\n%d passed, %d failed\n' "$PASS" "$FAIL"
[ "$FAIL" -eq 0 ]

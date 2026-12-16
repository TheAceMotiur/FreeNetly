#!/usr/bin/env bash
#
# Checks that the helper refuses bad input before it changes anything.
# Run as a normal user: bash tests/helper-validation.sh
#
set -u

HELPER="$(dirname "$0")/../deploy/freenetly-helper"
FAILED=0

expect_fail() {
    local name="$1"
    shift

    if output=$(bash "$HELPER" "$@" 2>&1); then
        echo "FAIL $name: the helper accepted bad input"
        FAILED=1
    else
        echo "ok   $name"
    fi
}

expect_fail 'bad domain' site:create 'not a domain' 8.3
expect_fail 'bad alias' alias:add example.com 'bad alias'
expect_fail 'unknown PHP' site:php example.com 9.9
expect_fail 'path outside the site' file:read example.com '../etc/passwd'
expect_fail 'bad archive name' file:zip example.com public_html 'x.php'
expect_fail 'update from another site' panel:update 'https://example.com/panel.tar.gz'
expect_fail 'bad file mode' file:chmod example.com public_html/a 9999
expect_fail 'bad FTP name' ftp:delete 'root'
expect_fail 'bad FTP connection id' ftp:disconnect 'abc'
expect_fail 'long search text' file:search example.com "$(printf 'a%.0s' {1..90})"
expect_fail 'search text with a glob' file:search example.com 'a*'
expect_fail 'missing argument' file:read
expect_fail 'bad DNS zone' dns:zone:sync 'not a domain'
expect_fail 'bad subdomain folder' subdomain:add blog.example.com example.com '../etc'
expect_fail 'bad network host' network:ping 'bad host'
expect_fail 'bad dnssec zone' dns:dnssec-enable 'not a domain'
expect_fail 'unknown action' does:not-exist
expect_fail 'bad subdomain secure folder' subdomain:secure blog.example.com example.com '../etc' owner@example.com
expect_fail 'bad git repository' git:pull example.com 'https://evil.test/owner/repo.git' main public_html
expect_fail 'bad git branch' git:pull example.com 'git@github.com:owner/repo.git' '-x' public_html
expect_fail 'bad git folder' git:pull example.com 'git@github.com:owner/repo.git' main '../etc'
expect_fail 'bad site check domain' site:check 'not a domain'
expect_fail 'bad cron run user' cron:run 1 root id
expect_fail 'bad deploy key domain' git:key 'not a domain'

if [ "$FAILED" -ne 0 ]; then
    echo 'The helper checks failed.'
    exit 1
fi

echo 'All helper checks passed.'

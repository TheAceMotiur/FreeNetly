#!/usr/bin/env bash
#
# FreeNetly control panel installer.
#
# Installs Apache, MariaDB and PHP, then installs the panel itself behind
# Apache on its own port. Run as root:
#
#   sudo ./install.sh
#
# The user panel listens on HTTPS port 2083. The admin panel (WHM style)
# listens on HTTPS port 2087. HTTP ports 2082 and 2086 redirect to them.
#
# Options (or environment variables):
#   --port=2083                 HTTPS port for the user panel
#   --admin-port=2087           HTTPS port for the admin panel
#   --email=you@example.com     Contact email for alerts and Let's Encrypt
#   --github=owner/repo         GitHub page for updates (default: TheAceMotiur/FreeNetly)
#   --ref=main                  Branch of that page
#   --ip=203.0.113.10           Address for the panel URL and its certificate
#   --panel-host=panel.example.com  Host name for a trusted panel certificate
#   --check                     Test the server and stop. Change nothing.
#
# To install without a local copy, pipe this file from GitHub:
#
#   curl -fsSL https://raw.githubusercontent.com/TheAceMotiur/FreeNetly/main/install.sh | sudo bash
#
set -euo pipefail

PORT_WAS_SET=0
[ -z "${PANEL_PORT:-}" ] || PORT_WAS_SET=1
ADMIN_PORT_WAS_SET=0
[ -z "${PANEL_ADMIN_PORT:-}" ] || ADMIN_PORT_WAS_SET=1
HTTP_PORT_WAS_SET=0
[ -z "${PANEL_HTTP_PORT:-}" ] || HTTP_PORT_WAS_SET=1
ADMIN_HTTP_PORT_WAS_SET=0
[ -z "${PANEL_ADMIN_HTTP_PORT:-}" ] || ADMIN_HTTP_PORT_WAS_SET=1
PANEL_PORT="${PANEL_PORT:-2083}"
PANEL_ADMIN_PORT="${PANEL_ADMIN_PORT:-2087}"
PANEL_HTTP_PORT="${PANEL_HTTP_PORT:-2082}"
PANEL_ADMIN_HTTP_PORT="${PANEL_ADMIN_HTTP_PORT:-2086}"
CONTACT_EMAIL_WAS_SET=0
{ [ -z "${PANEL_CONTACT_EMAIL:-}" ] && [ -z "${ADMIN_EMAIL:-}" ]; } || CONTACT_EMAIL_WAS_SET=1
CONTACT_EMAIL="${PANEL_CONTACT_EMAIL:-${ADMIN_EMAIL:-admin@freenetly.local}}"
GITHUB_REPO_WAS_SET=0
[ -z "${PANEL_GITHUB_REPO:-}" ] || GITHUB_REPO_WAS_SET=1
GITHUB_REF_WAS_SET=0
[ -z "${PANEL_GITHUB_REF:-}" ] || GITHUB_REF_WAS_SET=1
GITHUB_REPO="${PANEL_GITHUB_REPO:-TheAceMotiur/FreeNetly}"
GITHUB_REF="${PANEL_GITHUB_REF:-main}"
SERVER_IP_OPTION="${PANEL_SERVER_IP:-}"
PANEL_SSL_HOST_CHOSEN="${PANEL_SSL_HOST:-}"
CHECK_ONLY=0

PANEL_DIR="/var/www/freenetly-panel"
PANEL_DB="freenetly_panel"
PANEL_DB_USER="freenetly_panel"
HELPER="/usr/local/sbin/freenetly-helper"
VHOST_TEMPLATE="/usr/local/share/freenetly/vhost.stub"
CREDENTIALS_FILE="/root/freenetly-panel-credentials.txt"

# The path is empty when the file is piped from GitHub, for example with
# "curl ... | bash". The panel is then read from GitHub a few lines below.
SOURCE_DIR=""
SOURCE_FROM_GITHUB=0
SCRIPT_PATH="${BASH_SOURCE[0]:-}"
if [ -n "$SCRIPT_PATH" ] && [ -f "$SCRIPT_PATH" ]; then
    SOURCE_DIR="$(cd "$(dirname "$SCRIPT_PATH")" && pwd)"
fi

log() { printf '\n\033[1;34m==>\033[0m %s\n' "$*"; }
info() { printf '    %s\n' "$*"; }
die() { printf '\n\033[1;31mERROR:\033[0m %s\n' "$*" >&2; exit 1; }

# Read one value from the panel .env that an earlier install wrote.
# The file is missing on a first install. Return nothing, do not fail.
env_prev() {
    [ -f "$PANEL_DIR/.env" ] || return 0
    sed -n "s/^$1=//p" "$PANEL_DIR/.env" | tail -n1 | sed -e 's/^"*//' -e 's/"*$//'
}

# Never stop without a word. This says which line failed and why.
on_error() {
    local code="$1"
    local line="$2"
    local command="$3"

    printf '\n\033[1;31mERROR:\033[0m The installer stopped at line %s.\n' "$line" >&2
    printf '    Command: %s\n' "$command" >&2
    printf '    Exit code: %s\n' "$code" >&2
    printf '    Run it again and send this text: sudo bash install.sh 2>&1 | tee /root/install.log\n' >&2
    exit "$code"
}
trap 'on_error "$?" "$LINENO" "$BASH_COMMAND"' ERR

for argument in "$@"; do
    case "$argument" in
        --port=*) PANEL_PORT="${argument#*=}"; PORT_WAS_SET=1 ;;
        --admin-port=*) PANEL_ADMIN_PORT="${argument#*=}"; ADMIN_PORT_WAS_SET=1 ;;
        --http-port=*) PANEL_HTTP_PORT="${argument#*=}"; HTTP_PORT_WAS_SET=1 ;;
        --admin-http-port=*) PANEL_ADMIN_HTTP_PORT="${argument#*=}"; ADMIN_HTTP_PORT_WAS_SET=1 ;;
        --email=*) CONTACT_EMAIL="${argument#*=}"; CONTACT_EMAIL_WAS_SET=1 ;;
        --github=*) GITHUB_REPO="${argument#*=}"; GITHUB_REPO_WAS_SET=1 ;;
        --ref=*) GITHUB_REF="${argument#*=}"; GITHUB_REF_WAS_SET=1 ;;
        --ip=*) SERVER_IP_OPTION="${argument#*=}" ;;
        --panel-host=*) PANEL_SSL_HOST_CHOSEN="${argument#*=}" ;;
        --check) CHECK_ONLY=1 ;;
        -h|--help)
            if [ -n "$SCRIPT_PATH" ] && [ -f "$SCRIPT_PATH" ]; then
                sed -n '2,25p' "$SCRIPT_PATH" | sed 's/^# \{0,1\}//'
            else
                printf 'FreeNetly installer. Options: --port= --admin-port= --email= --github= --ref= --ip= --panel-host= --check\n'
            fi
            exit 0
            ;;
        *) die "Unknown option: $argument" ;;
    esac
done

# Keep custom ports of an earlier install unless the user gave new ones.
if [ "$PORT_WAS_SET" = "0" ]; then
    OLD_PORT="$(env_prev PANEL_PORT)"
    [ -z "$OLD_PORT" ] || PANEL_PORT="$OLD_PORT"
fi
if [ "$ADMIN_PORT_WAS_SET" = "0" ]; then
    OLD_PORT="$(env_prev PANEL_ADMIN_PORT)"
    [ -z "$OLD_PORT" ] || PANEL_ADMIN_PORT="$OLD_PORT"
fi
if [ "$HTTP_PORT_WAS_SET" = "0" ]; then
    OLD_PORT="$(env_prev PANEL_HTTP_PORT)"
    [ -z "$OLD_PORT" ] || PANEL_HTTP_PORT="$OLD_PORT"
fi
if [ "$ADMIN_HTTP_PORT_WAS_SET" = "0" ]; then
    OLD_PORT="$(env_prev PANEL_ADMIN_HTTP_PORT)"
    [ -z "$OLD_PORT" ] || PANEL_ADMIN_HTTP_PORT="$OLD_PORT"
fi

PORTS="$PANEL_PORT $PANEL_ADMIN_PORT $PANEL_HTTP_PORT $PANEL_ADMIN_HTTP_PORT"
for port in $PORTS; do
    [[ "$port" =~ ^[0-9]+$ ]] || die "Every port must be a number."
    [ "$port" -ge 1 ] && [ "$port" -le 65535 ] || die "Every port must be between 1 and 65535."
done
[ "$(printf '%s\n' $PORTS | sort -u | wc -l)" -eq 4 ] || die "The four ports must be different."

if [ -n "$SERVER_IP_OPTION" ]; then
    [[ "$SERVER_IP_OPTION" =~ ^[0-9A-Fa-f:.]+$ ]] || die "--ip must be an IPv4 or an IPv6 address."
fi

[ "$(id -u)" -eq 0 ] || die "Run this script as root: sudo ./install.sh"

# The server user that runs the installer is the default panel admin login.
INSTALL_USER="${SUDO_USER:-$(id -un)}"
if ! id -u "$INSTALL_USER" >/dev/null 2>&1; then
    INSTALL_USER="$(id -un)"
fi

[ -f /etc/os-release ] || die "This installer needs Debian or Ubuntu."
# shellcheck disable=SC1091
. /etc/os-release
case "${ID:-}" in
    debian|ubuntu|linuxmint|pop) ;;
    *) die "This installer supports Debian, Ubuntu, Linux Mint and Pop!_OS. Found: ${ID:-unknown}" ;;
esac

command -v systemctl >/dev/null 2>&1 || die "This installer needs systemd."
command -v apt-get >/dev/null 2>&1 || die "This installer needs apt."

random_string() {
    local length="${1:-24}"

    if command -v openssl >/dev/null 2>&1; then
        openssl rand -base64 64 | tr -dc 'A-Za-z0-9' | cut -c1-"$length"
    else
        head -c 128 /dev/urandom | tr -dc 'A-Za-z0-9' | cut -c1-"$length"
    fi
}

wait_for_apt() {
    local waited=0

    while true; do
        local busy=1

        if command -v fuser >/dev/null 2>&1; then
            fuser /var/lib/dpkg/lock-frontend >/dev/null 2>&1 && busy=0
            fuser /var/lib/apt/lists/lock >/dev/null 2>&1 && busy=0
        fi

        pgrep -x apt-get >/dev/null 2>&1 && busy=0
        pgrep -x apt >/dev/null 2>&1 && busy=0
        pgrep -x dpkg >/dev/null 2>&1 && busy=0

        [ "$busy" -eq 1 ] && return 0

        [ "$waited" -ge 900 ] && die "The package manager is busy. Stop the update, then run this script again."
        info "The package manager is busy. Waiting..."
        sleep 10
        waited=$((waited + 10))
    done
}

# packages.sury.org carries PHP 5.6 to the current release for Debian and
# Ubuntu. Add its signing key and package list once.
ensure_sury_php_repo() {
    local codename keyring_deb

    if grep -qs 'packages\.sury\.org/php' \
        /etc/apt/sources.list.d/*.list /etc/apt/sources.list.d/*.sources 2>/dev/null; then
        return 0
    fi

    if [ ! -f /usr/share/keyrings/debsuryorg-archive-keyring.gpg ]; then
        keyring_deb=$(mktemp /tmp/debsuryorg-keyring.XXXXXX.deb) || return 1
        if ! curl -fsSL --proto '=https' --max-time 60 -o "$keyring_deb" \
            https://packages.sury.org/debsuryorg-archive-keyring.deb; then
            rm -f "$keyring_deb"
            return 1
        fi
        if ! dpkg -i "$keyring_deb" >/dev/null 2>&1; then
            rm -f "$keyring_deb"
            return 1
        fi
        rm -f "$keyring_deb"
    fi

    codename=$(. /etc/os-release && printf '%s' "${UBUNTU_CODENAME:-${VERSION_CODENAME:-}}") || return 1
    [ -n "$codename" ] || return 1

    printf 'deb [signed-by=/usr/share/keyrings/debsuryorg-archive-keyring.gpg] https://packages.sury.org/php/ %s main\n' "$codename" \
        > /etc/apt/sources.list.d/php.list || return 1
    chmod 0644 /etc/apt/sources.list.d/php.list 2>/dev/null || true
    return 0
}

# Add PHP 5.6 to 8.6 for the PHP selector. Existing versions stay as they are.
install_php_versions_stack() {
    local versions="5.6 7.0 7.1 7.2 7.3 7.4 8.0 8.1 8.2 8.3 8.4 8.5 8.6"
    local version suffix package default_version=""
    local packages=()
    local missing=0
    local apt_log reason

    if command -v php >/dev/null 2>&1; then
        default_version=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null || true)
    fi

    for version in $versions; do
        if [ -f "/etc/php/$version/fpm/php-fpm.conf" ] && [ -x "/usr/sbin/php-fpm$version" ]; then
            continue
        fi
        missing=1
    done

    if [ "$missing" = "1" ]; then
        ensure_sury_php_repo || return 1
        apt_log=$(mktemp /tmp/freenetly-php-apt-XXXXXX) || return 1

        if ! DEBIAN_FRONTEND=noninteractive apt-get -o DPkg::Lock::Timeout=120 update -q >>"$apt_log" 2>&1; then
            reason=$(grep -E '^(E:|Err:|.*Unable to locate|.*[Dd]ependency|dpkg: error)' "$apt_log" | tail -n 2 | tr '\n' ' ' || true)
            info "The PHP package list could not be updated.${reason:+ apt said: $reason}"
            rm -f "$apt_log"
            return 1
        fi

        for version in $versions; do
            if [ -f "/etc/php/$version/fpm/php-fpm.conf" ] && [ -x "/usr/sbin/php-fpm$version" ]; then
                continue
            fi
            for suffix in cli fpm common mysql json curl mbstring xml zip gd intl bcmath soap sqlite3 opcache; do
                package="php$version-$suffix"
                if apt-cache show "$package" >/dev/null 2>&1; then
                    packages+=("$package")
                fi
            done
        done

        if [ "${#packages[@]}" -gt 0 ]; then
            if ! DEBIAN_FRONTEND=noninteractive apt-get -o DPkg::Lock::Timeout=120 \
                install -y -q "${packages[@]}" >>"$apt_log" 2>&1; then
                reason=$(grep -E '^(E:|Err:|.*Unable to locate|.*[Dd]ependency|dpkg: error)' "$apt_log" | tail -n 2 | tr '\n' ' ' || true)
                info "The extra PHP versions could not be installed.${reason:+ apt said: $reason}"
                rm -f "$apt_log"
                return 1
            fi
        fi
        rm -f "$apt_log"
    fi

    for version in $versions; do
        if [ ! -f "/etc/php/$version/fpm/php-fpm.conf" ]; then
            info "PHP $version is not installed."
            return 1
        fi
    done

    if [ -n "$default_version" ] && [ -x "/usr/bin/php$default_version" ]; then
        update-alternatives --set php "/usr/bin/php$default_version" >/dev/null 2>&1 || true
    fi
    return 0
}

# Put the newest ionCube Loader on every PHP version that has a loader.
# The selector lists it as an extension, so each site can turn it on or off.
install_ioncube_loaders() {
    local arch version conf loader sapi loader_version version_so work
    local installed=""
    local missing=""
    local reload_versions=()

    case "$(uname -m)" in
        x86_64|amd64) arch="x86-64" ;;
        aarch64|arm64) arch="aarch64" ;;
        armv7l|armv7*) arch="armv7l" ;;
        *) info "The ionCube Loader has no package for this machine type ($(uname -m))."; return 1 ;;
    esac

    work=$(mktemp -d /tmp/freenetly-ioncube-XXXXXX) || return 1
    if ! curl -fsSL --proto '=https' --max-time 180 -o "$work/ioncube.tar.gz" \
        "https://downloads.ioncube.com/loader_downloads/ioncube_loaders_lin_$arch.tar.gz"; then
        rm -rf "$work"
        return 1
    fi
    if ! tar -xzf "$work/ioncube.tar.gz" -C "$work"; then
        rm -rf "$work"
        return 1
    fi

    version_so=$(ls "$work"/ioncube/ioncube_loader_lin_*.so 2>/dev/null | grep -v '_ts\.so$' | sort -V | tail -n 1 || true)
    loader_version=$({ grep -a -o 'version: [0-9][0-9.]*' "$version_so" 2>/dev/null || true; } | sed 's/^version: //' | tail -n 1)
    [ -n "$loader_version" ] || loader_version="unknown"

    install -d -o root -g root -m 0755 /usr/lib/php/ioncube || { rm -rf "$work"; return 1; }

    for conf in /etc/php/*/fpm/php-fpm.conf; do
        [ -f "$conf" ] || continue
        version=$(basename "$(dirname "$(dirname "$conf")")")
        loader="$work/ioncube/ioncube_loader_lin_$version.so"

        if [ ! -f "$loader" ]; then
            rm -f "/etc/php/$version/mods-available/ioncube.ini" \
                "/etc/php/$version/fpm/conf.d/00-ioncube.ini" \
                "/etc/php/$version/cli/conf.d/00-ioncube.ini"
            missing="$missing $version"
            continue
        fi

        if ! install -m 0755 -o root -g root "$loader" "/usr/lib/php/ioncube/ioncube_loader_lin_$version.so"; then
            rm -rf "$work"
            return 1
        fi

        if ! printf '; ionCube Loader %s\nzend_extension=/usr/lib/php/ioncube/ioncube_loader_lin_%s.so\n' \
            "$loader_version" "$version" > "/etc/php/$version/mods-available/ioncube.ini"; then
            rm -rf "$work"
            return 1
        fi
        chown root:root "/etc/php/$version/mods-available/ioncube.ini" 2>/dev/null || true
        chmod 0644 "/etc/php/$version/mods-available/ioncube.ini" 2>/dev/null || true

        for sapi in fpm cli; do
            if [ -d "/etc/php/$version/$sapi/conf.d" ]; then
                ln -sfn ../mods-available/ioncube.ini "/etc/php/$version/$sapi/conf.d/00-ioncube.ini" || true
            fi
        done

        installed="$installed $version"
        reload_versions+=("$version")
    done

    printf '%s\n' "$loader_version" > /usr/lib/php/ioncube/VERSION || true
    chown root:root /usr/lib/php/ioncube/VERSION 2>/dev/null || true
    chmod 0644 /usr/lib/php/ioncube/VERSION 2>/dev/null || true

    rm -rf "$work"

    info "ionCube Loader $loader_version installed for PHP:${installed:- none}."
    if [ -n "$missing" ]; then
        info "ionCube Loader is not available for PHP:$missing. ionCube has no loader for that version."
    fi

    if [ "${#reload_versions[@]}" -gt 0 ]; then
        for version in "${reload_versions[@]}"; do
            if systemctl is-active --quiet "php$version-fpm"; then
                systemctl reload "php$version-fpm" >/dev/null 2>&1 || true
            fi
        done
    fi
    return 0
}

# When the project files are not next to the script, read them from GitHub.
if [ ! -f "$SOURCE_DIR/deploy/freenetly-helper" ]; then
    [[ "$GITHUB_REPO" =~ ^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$ ]] || die "PANEL_GITHUB_REPO must look like owner/repo."
    [[ "$GITHUB_REF" =~ ^[A-Za-z0-9._/-]+$ ]] || die "PANEL_GITHUB_REF has an unsupported name."
    command -v curl >/dev/null 2>&1 || die "This installer needs curl to download the panel from GitHub."

    WORK_DIR="$(mktemp -d)"
    trap 'rm -rf "$WORK_DIR"' EXIT

    info "Downloading the panel from GitHub ($GITHUB_REPO, $GITHUB_REF). This can take a minute."
    curl --fail --silent --show-error --location --proto '=https' --max-filesize 268435456 \
        --output "$WORK_DIR/source.tar.gz" \
        "https://github.com/$GITHUB_REPO/archive/refs/heads/$GITHUB_REF.tar.gz" \
        || die "The download from GitHub failed. Check the network and the repository name."
    tar -xzf "$WORK_DIR/source.tar.gz" -C "$WORK_DIR" || die "The GitHub archive cannot be opened."

    SOURCE_DIR="$(find "$WORK_DIR" -mindepth 1 -maxdepth 2 -name artisan -printf '%h\n' 2>/dev/null | head -n 1)" || true
    [ -n "$SOURCE_DIR" ] || die "The GitHub archive has no panel files."
    SOURCE_FROM_GITHUB=1
fi

# The GitHub download lives in a temp folder that leaves at the end, so the
# panel cannot copy an update from it later. The update page then uses GitHub.
UPDATE_SOURCE_VALUE="$SOURCE_DIR"
[ "$SOURCE_FROM_GITHUB" = "0" ] || UPDATE_SOURCE_VALUE=""

[ -f "$SOURCE_DIR/deploy/freenetly-helper" ] || die "Missing deploy/freenetly-helper."
[ -f "$SOURCE_DIR/deploy/vhost.stub" ] || die "Missing deploy/vhost.stub."

if [ "$CHECK_ONLY" = "1" ]; then
    log "Preflight check only. Nothing is changed."
    info "OS: ${PRETTY_NAME:-unknown}"
    info "Panel folder: $SOURCE_DIR"
    info "Addresses: $(hostname -I 2>/dev/null | xargs)"

    CHECK_IP="${SERVER_IP_OPTION:-$(hostname -I 2>/dev/null | awk '{print $1}')}"
    info "Panel address: ${CHECK_IP:-unknown}"
    case "${CHECK_IP:-}" in
        10.*|192.168.*|127.*|172.1[6-9].*|172.2[0-9].*|172.3[0-1].*)
            info "Warning: $CHECK_IP is a private address. Add --ip=<public address> so the panel URL and the panel certificate are right." ;;
    esac

    for port in $PORTS; do
        if ss -ltn 2>/dev/null | grep -qE "[:.]$port[[:space:]]"; then
            info "Port $port: in use"
        else
            info "Port $port: free"
        fi
    done

    info "Disk free on /var: $(df -h /var 2>/dev/null | awk 'NR==2 { print $4 }')"

    for tool in php apt-get systemctl openssl rsync curl tar unzip; do
        if command -v "$tool" >/dev/null 2>&1; then
            info "$tool: yes"
        else
            info "$tool: missing"
        fi
    done

    if curl -fsS --max-time 10 -o /dev/null https://getcomposer.org/installer; then
        info "Internet for Composer: yes"
    else
        info "Internet for Composer: no"
    fi

    if command -v wp >/dev/null 2>&1; then
        info "WP-CLI: yes"
    else
        info "WP-CLI: no (install.sh downloads it)"
    fi

    if dpkg -s vsftpd >/dev/null 2>&1; then
        info "vsftpd: installed"
    else
        info "vsftpd: not installed"
    fi

    log "Check is done."
    exit 0
fi

PANEL_DB_PASS="${PANEL_DB_PASS:-}"
if [ -z "$PANEL_DB_PASS" ] && [ -f "$PANEL_DIR/.env" ]; then
    PANEL_DB_PASS="$(sed -n 's/^DB_PASSWORD=//p' "$PANEL_DIR/.env" | head -1)"
fi
[ -n "$PANEL_DB_PASS" ] || PANEL_DB_PASS="$(random_string 28)"

# Keep the app key on an update, so sessions keep working.
APP_KEY_PREV=""
if [ -f "$PANEL_DIR/.env" ]; then
    APP_KEY_PREV="$(sed -n 's/^APP_KEY=//p' "$PANEL_DIR/.env" | head -1)"
fi

# On an update, keep the contact email unless the user gave a new one.
if [ "$CONTACT_EMAIL_WAS_SET" = "0" ] && [ -f "$CREDENTIALS_FILE" ]; then
    CONTACT_EMAIL_SAVED="$(sed -n -e 's/^Contact email:[[:space:]]*//p' -e 's/^Admin email:[[:space:]]*//p' "$CREDENTIALS_FILE" | head -1)"
    [ -z "$CONTACT_EMAIL_SAVED" ] || CONTACT_EMAIL="$CONTACT_EMAIL_SAVED"
fi

log "Step 1 of 8: install system packages"
wait_for_apt

export DEBIAN_FRONTEND=noninteractive

# Postfix asks questions on a new install. Answer them in advance.
MAIL_HOSTNAME="$(hostname -f 2>/dev/null || hostname)"
printf 'postfix postfix/main_mailer_type select Internet Site\npostfix postfix/mailname string %s\n' \
    "$MAIL_HOSTNAME" | debconf-set-selections
apt-get update -q

# phpMyAdmin: do not let the package configure a web server or a control
# database user. The installer adds its own Apache alias and config below.
printf '%s\n' \
    'phpmyadmin phpmyadmin/reconfigure-webserver multiselect ' \
    'phpmyadmin phpmyadmin/dbconfig-install boolean false' \
    | debconf-set-selections

apt-get install -y -q \
    apache2 \
    mariadb-server \
    mariadb-client \
    php \
    libapache2-mod-php \
    php-cli \
    php-mysql \
    php-sqlite3 \
    php-mbstring \
    php-xml \
    php-curl \
    php-zip \
    php-gd \
    php-intl \
    php-bcmath \
    php-soap \
    php-fpm \
    libapache2-mod-fcgid \
    certbot \
    acl \
    quota \
    openssl \
    phpmyadmin \
    curl \
    unzip \
    zip \
    vsftpd \
    bind9 \
    bind9-utils \
    bind9-dnsutils \
    iputils-ping \
    traceroute \
    postfix \
    postfix-mysql \
    dovecot-core \
    dovecot-imapd \
    dovecot-pop3d \
    dovecot-mysql \
    opendkim \
    opendkim-tools \
    git \
    openssh-client \
    rsync

# Mail protection and off-site copy tools. The panel still works when one of
# these is missing; the page shows a clear message.
for extra in spamassassin clamav-daemon amavisd-new rclone dovecot-sieve dovecot-lmtpd; do
    if ! dpkg -s "$extra" >/dev/null 2>&1; then
        DEBIAN_FRONTEND=noninteractive apt-get install -y -q "$extra" >/dev/null 2>&1 \
            || info "$extra is not installed. The panel shows a message when it is needed."
    fi
done

# Roundcube webmail with SQLite. The helper connects it to the local mail
# server after Step 7c.
printf '%s\n' \
    'roundcube-core roundcube/dbconfig-install boolean true' \
    'roundcube-core roundcube/database-type select sqlite3' \
    | debconf-set-selections
if ! dpkg -s roundcube >/dev/null 2>&1; then
    ROUNDCUBE_LOG="$(mktemp /tmp/freenetly-roundcube-XXXXXX)"

    if ! apt-cache show roundcube >/dev/null 2>&1 && ! apt-cache show roundcube-core >/dev/null 2>&1; then
        DEBIAN_FRONTEND=noninteractive apt-get update -q >>"$ROUNDCUBE_LOG" 2>&1 || true
    fi

    if ! apt-cache show roundcube >/dev/null 2>&1 && ! apt-cache show roundcube-core >/dev/null 2>&1 \
        && command -v add-apt-repository >/dev/null 2>&1; then
        add-apt-repository -y universe >>"$ROUNDCUBE_LOG" 2>&1 || true
        DEBIAN_FRONTEND=noninteractive apt-get update -q >>"$ROUNDCUBE_LOG" 2>&1 || true
    fi

    ROUNDCUBE_OK=0
    for ROUNDCUBE_PKGS in "roundcube roundcube-sqlite3" "roundcube" "roundcube-core roundcube-sqlite3"; do
        # shellcheck disable=SC2086
        if DEBIAN_FRONTEND=noninteractive apt-get install -y -q $ROUNDCUBE_PKGS >>"$ROUNDCUBE_LOG" 2>&1; then
            ROUNDCUBE_OK=1
            break
        fi
    done

    if [ "$ROUNDCUBE_OK" != "1" ]; then
        ROUNDCUBE_REASON="$(grep -E '^(E:|Err:|.*Unable to locate|.*[Dd]ependency|dpkg: error)' "$ROUNDCUBE_LOG" | tail -n 2 | tr '\n' ' ' || true)"
        info "Roundcube is not installed. Use the Webmail button on the Mail delivery page.${ROUNDCUBE_REASON:+ apt said: $ROUNDCUBE_REASON}"
    fi

    rm -f "$ROUNDCUBE_LOG"
fi

PHP_VER="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"

# The FPM package can differ from the CLI package. Follow the FPM directory.
if [ ! -d "/etc/php/$PHP_VER/fpm/pool.d" ]; then
    fpm_dir="$(ls -d /etc/php/*/fpm/pool.d 2>/dev/null | head -1)"
    if [ -n "$fpm_dir" ]; then
        PHP_VER="$(basename "$(dirname "$(dirname "$fpm_dir")")")"
    fi
fi

# Add PHP 5.6 to 8.6 for the PHP selector, with the newest ionCube Loader.
# The panel still uses the PHP version it was installed with by default.
info "Adding PHP versions 5.6 to 8.6 and the ionCube Loader. This can take a few minutes."
if ! install_php_versions_stack; then
    info "Some PHP versions are not installed. Run install.sh again, or use Packages > Install PHP versions and ionCube."
fi
if ! install_ioncube_loaders; then
    info "The ionCube Loader is not installed. Run install.sh again, or use Packages > Install PHP versions and ionCube."
fi

# Every site runs in its own PHP-FPM pool. Apache talks to FPM, not mod_php.
a2enmod rewrite headers ssl proxy proxy_fcgi setenvif >/dev/null
a2dismod "php$PHP_VER" >/dev/null 2>&1 || true

log "Step 2 of 8: start Apache and MariaDB"
systemctl enable --now apache2 >/dev/null 2>&1 || true
systemctl enable --now mariadb >/dev/null 2>&1 || true

for _ in $(seq 1 30); do
    mariadb -e 'SELECT 1' >/dev/null 2>&1 && break
    sleep 2
done

mariadb -e 'SELECT 1' >/dev/null 2>&1 || die "MariaDB did not start. Check: journalctl -u mariadb"

log "Step 3 of 8: create the panel database and user"
mariadb <<SQL
CREATE DATABASE IF NOT EXISTS \`$PANEL_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$PANEL_DB_USER'@'localhost' IDENTIFIED BY '$PANEL_DB_PASS';
ALTER USER '$PANEL_DB_USER'@'localhost' IDENTIFIED BY '$PANEL_DB_PASS';
GRANT ALL PRIVILEGES ON *.* TO '$PANEL_DB_USER'@'localhost' WITH GRANT OPTION;
FLUSH PRIVILEGES;
SQL

log "Step 4 of 8: install Composer"
if ! command -v composer >/dev/null 2>&1; then
    # Use mktemp: root cannot always overwrite a file that another user left
    # in /tmp on systems with fs.protected_regular enabled.
    COMPOSER_SETUP="$(mktemp /tmp/composer-setup.XXXXXX.php)"
    curl -sS https://getcomposer.org/installer -o "$COMPOSER_SETUP"
    php "$COMPOSER_SETUP" --install-dir=/usr/local/bin --filename=composer --quiet
    rm -f "$COMPOSER_SETUP"
fi

log "Step 5 of 8: copy the panel files"
mkdir -p "$PANEL_DIR"

if [ -f "$PANEL_DIR/.env" ]; then
    cp "$PANEL_DIR/.env" "/root/freenetly-panel.env.bak.$(date +%s)"
fi

command -v rsync >/dev/null 2>&1 || die "rsync is missing. Run: apt-get install -y rsync"
info "Copying from $SOURCE_DIR to $PANEL_DIR..."

rsync -a --delete \
    --exclude '.git' \
    --exclude 'node_modules' \
    --exclude 'vendor' \
    --exclude '.env' \
    --exclude '.env.*' \
    --exclude 'database.sqlite' \
    --exclude 'storage/logs/*' \
    --exclude 'storage/framework/cache/data/*' \
    --exclude 'storage/framework/sessions/*' \
    --exclude 'storage/framework/views/*' \
    --exclude 'bootstrap/cache/*.php' \
    "$SOURCE_DIR"/ "$PANEL_DIR"/

info "Files are copied."

SERVER_IP="${SERVER_IP_OPTION:-$(hostname -I 2>/dev/null | awk '{print $1}')}"
[ -n "$SERVER_IP" ] || SERVER_IP="127.0.0.1"

case "$SERVER_IP" in
    10.*|192.168.*|127.*|172.1[6-9].*|172.2[0-9].*|172.3[0-1].*)
        info "Note: $SERVER_IP is a private address. If this server has a public address, run the installer with --ip=<public address>." ;;
esac

# Keep the admin allow list and the alert address over an update.
# The value is written again with one pair of quotes, so a quoted value
# would break it.
ALERTS_PREV="$(env_prev PANEL_ALERTS)"
ALERT_EMAIL_PREV="$(env_prev PANEL_ALERT_EMAIL)"
ADMIN_IPS_PREV="$(env_prev PANEL_ADMIN_IPS)"
OFFSITE_CMD_PREV="$(env_prev PANEL_OFFSITE_CMD)"
WEBHOOK_PREV="$(env_prev PANEL_WEBHOOK_URL)"
SESSION_MINUTES_PREV="$(env_prev PANEL_SESSION_MINUTES)"
BACKUP_KEEP_PREV="$(env_prev PANEL_BACKUP_KEEP_DAYS)"
WEBMAIL_PREV="$(env_prev PANEL_WEBMAIL_URL)"
ACTIVITY_KEEP_PREV="$(env_prev PANEL_ACTIVITY_KEEP_DAYS)"
TRUSTED_PROXIES_PREV="$(env_prev PANEL_TRUSTED_PROXIES)"
PUBLIC_URL_PREV="$(env_prev PANEL_PUBLIC_URL)"
FORCE_HTTPS_PREV="$(env_prev PANEL_FORCE_HTTPS)"
TRIAL_DAYS_PREV="$(env_prev PANEL_TRIAL_DAYS)"
LICENSE_REQUIRED_PREV="$(env_prev PANEL_LICENSE_REQUIRED)"
BILLING_URL_PREV="$(env_prev PANEL_BILLING_URL)"
BILLING_API_KEY_PREV="$(env_prev PANEL_BILLING_API_KEY)"
LICENSE_KEY_PREV="$(env_prev PANEL_LICENSE_KEY)"
STAGING_KEEP_PREV="$(env_prev PANEL_STAGING_KEEP_DAYS)"
[ -n "$TRIAL_DAYS_PREV" ] || TRIAL_DAYS_PREV=14
[ -n "$LICENSE_REQUIRED_PREV" ] || LICENSE_REQUIRED_PREV=true
[ -n "$STAGING_KEEP_PREV" ] || STAGING_KEEP_PREV=14
[ -n "$ACTIVITY_KEEP_PREV" ] || ACTIVITY_KEEP_PREV=90
[ -n "$FORCE_HTTPS_PREV" ] || FORCE_HTTPS_PREV=false
PHP_DEFAULT_PREV="$(env_prev PANEL_DEFAULT_PHP)"
GITHUB_REPO_PREV="$(env_prev PANEL_GITHUB_REPO)"
GITHUB_REF_PREV="$(env_prev PANEL_GITHUB_REF)"
ACME_EMAIL_PREV="$(env_prev PANEL_ACME_EMAIL)"
MAIL_MAILER_PREV="$(env_prev MAIL_MAILER)"
[ -n "$MAIL_MAILER_PREV" ] || MAIL_MAILER_PREV=sendmail
MAIL_FROM_PREV="$(env_prev MAIL_FROM_ADDRESS)"
[ -n "$MAIL_FROM_PREV" ] || MAIL_FROM_PREV="${CONTACT_EMAIL:-noreply@$MAIL_HOSTNAME}"
[ -n "$BACKUP_KEEP_PREV" ] || BACKUP_KEEP_PREV=14
# A new --github or --ref value wins over the value from the old .env.
if [ "$GITHUB_REPO_WAS_SET" = "1" ]; then GITHUB_REPO_PREV="$GITHUB_REPO"; fi
if [ "$GITHUB_REF_WAS_SET" = "1" ]; then GITHUB_REF_PREV="$GITHUB_REF"; fi
[ -n "$GITHUB_REPO_PREV" ] || GITHUB_REPO_PREV="$GITHUB_REPO"
[ -n "$GITHUB_REF_PREV" ] || GITHUB_REF_PREV="$GITHUB_REF"
[ -n "$ACME_EMAIL_PREV" ] || ACME_EMAIL_PREV="$CONTACT_EMAIL"
case "$ACME_EMAIL_PREV" in
    *@*.local|*@*.localhost|*@*.test|*@*.invalid|*@*.example) ACME_EMAIL_PREV="" ;;
esac
[ -n "$ALERTS_PREV" ] || ALERTS_PREV=true
[ -n "$ALERT_EMAIL_PREV" ] || ALERT_EMAIL_PREV="$CONTACT_EMAIL"
[ -n "$SESSION_MINUTES_PREV" ] || SESSION_MINUTES_PREV=30

# Use the PHP that this server has. Keep an older choice only when its FPM
# service still exists, or account creation fails on a newer PHP release.
if [ -z "$PHP_DEFAULT_PREV" ] || [ ! -f "/etc/php/$PHP_DEFAULT_PREV/fpm/php-fpm.conf" ]; then
    PHP_DEFAULT_PREV="$PHP_VER"
fi

PANEL_URL_BASE="${PUBLIC_URL_PREV%/}"
[ -n "$PANEL_URL_BASE" ] || PANEL_URL_BASE="https://$SERVER_IP:$PANEL_PORT"

cat > "$PANEL_DIR/.env" <<EOF
APP_NAME="FreeNetly Panel"
APP_ENV=production
APP_KEY=$APP_KEY_PREV
APP_DEBUG=false
APP_URL=$PANEL_URL_BASE

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US

APP_MAINTENANCE_DRIVER=file
BCRYPT_ROUNDS=12

LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=$PANEL_DB
DB_USERNAME=$PANEL_DB_USER
DB_PASSWORD=$PANEL_DB_PASS

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=true

BROADCAST_CONNECTION=log
FILESYSTEM_DISK=local
QUEUE_CONNECTION=database
CACHE_STORE=file

MAIL_MAILER=$MAIL_MAILER_PREV
MAIL_SENDMAIL_PATH="/usr/sbin/sendmail -bs -i"
MAIL_FROM_ADDRESS="$MAIL_FROM_PREV"
MAIL_FROM_NAME="FreeNetly Panel"

PANEL_HELPER=$HELPER
PANEL_ACME_EMAIL=$ACME_EMAIL_PREV
PANEL_BACKUP_DIR=/var/backups/freenetly
PANEL_UPDATE_SOURCE=$UPDATE_SOURCE_VALUE
PANEL_GITHUB_REPO=$GITHUB_REPO_PREV
PANEL_GITHUB_REF=$GITHUB_REF_PREV
PANEL_ALERTS=$ALERTS_PREV
PANEL_ALERT_EMAIL=$ALERT_EMAIL_PREV
PANEL_ADMIN_IPS=$ADMIN_IPS_PREV
PANEL_ADMIN_USER=$INSTALL_USER
PANEL_OFFSITE_CMD="$OFFSITE_CMD_PREV"
PANEL_WEBHOOK_URL="$WEBHOOK_PREV"
PANEL_SESSION_MINUTES=$SESSION_MINUTES_PREV
PANEL_BACKUP_KEEP_DAYS=$BACKUP_KEEP_PREV
PANEL_WEBMAIL_URL="$WEBMAIL_PREV"
PANEL_DEFAULT_PHP=$PHP_DEFAULT_PREV
PANEL_ACTIVITY_KEEP_DAYS=$ACTIVITY_KEEP_PREV

# A reverse proxy or tunnel that ends HTTPS. Empty trusts none. Use "*" for
# a proxy that changes its address, then set PANEL_FORCE_HTTPS=true.
PANEL_TRUSTED_PROXIES="$TRUSTED_PROXIES_PREV"
PANEL_FORCE_HTTPS=$FORCE_HTTPS_PREV

# The public address when a tunnel or a proxy rewrites the Host header, for
# example https://panel.example.com. Empty uses the request address.
PANEL_PUBLIC_URL="$PUBLIC_URL_PREV"
PANEL_AUTH_LOG=/var/log/freenetly-auth.log
PANEL_DNS_IP=$SERVER_IP

PANEL_PORT=$PANEL_PORT
PANEL_ADMIN_PORT=$PANEL_ADMIN_PORT
PANEL_HTTP_PORT=$PANEL_HTTP_PORT
PANEL_ADMIN_HTTP_PORT=$PANEL_ADMIN_HTTP_PORT
PANEL_ENFORCE_PORTS=true

# License check. A new install works for PANEL_TRIAL_DAYS days without a key.
PANEL_LICENSE_REQUIRED=$LICENSE_REQUIRED_PREV
PANEL_TRIAL_DAYS=$TRIAL_DAYS_PREV
PANEL_BILLING_URL="$BILLING_URL_PREV"
PANEL_BILLING_API_KEY="$BILLING_API_KEY_PREV"
PANEL_LICENSE_KEY="$LICENSE_KEY_PREV"
PANEL_STAGING_KEEP_DAYS=$STAGING_KEEP_PREV
EOF

chown -R www-data:www-data "$PANEL_DIR"
chmod 640 "$PANEL_DIR/.env"
find "$PANEL_DIR/storage" "$PANEL_DIR/bootstrap/cache" -type d -exec chmod 775 {} +
find "$PANEL_DIR/storage" "$PANEL_DIR/bootstrap/cache" -type f -exec chmod 664 {} +

log "Step 6 of 8: install the panel"
composer install --working-dir="$PANEL_DIR" --no-dev --optimize-autoloader --no-interaction --quiet

if [ -z "$APP_KEY_PREV" ]; then
    runuser -u www-data -- php "$PANEL_DIR/artisan" key:generate --force >/dev/null
fi
runuser -u www-data -- php "$PANEL_DIR/artisan" migrate --force --no-interaction
# Start the trial clock on the first install. A saved start date stays.
runuser -u www-data -- php "$PANEL_DIR/artisan" panel:trial-start >/dev/null 2>&1 || true
info "Panel login: server user $INSTALL_USER (or root) with the server password. No panel password is generated."

log "Step 7 of 8: install the privileged helper"
install -d -m 0755 /usr/local/share/freenetly
install -m 0644 "$SOURCE_DIR/deploy/vhost.stub" "$VHOST_TEMPLATE"
install -m 0644 "$SOURCE_DIR/deploy/vhost-ssl.stub" /usr/local/share/freenetly/vhost-ssl.stub
install -m 0755 "$SOURCE_DIR/deploy/server-smoke-test.sh" /usr/local/share/freenetly/server-smoke-test.sh
install -m 0644 "$SOURCE_DIR/deploy/packages.conf" /usr/local/share/freenetly/packages.conf
install -d -m 0755 /usr/local/share/freenetly/pages
install -m 0644 "$SOURCE_DIR/deploy/pages/welcome.html" /usr/local/share/freenetly/pages/welcome.html
install -m 0644 "$SOURCE_DIR/deploy/pages/suspended.html" /usr/local/share/freenetly/pages/suspended.html
install -m 0644 "$SOURCE_DIR/deploy/pages/error.html" /usr/local/share/freenetly/pages/error.html
install -m 0750 -o root -g root "$SOURCE_DIR/deploy/freenetly-helper" "$HELPER"
"$HELPER" pages:refresh >/dev/null

cat > /etc/sudoers.d/freenetly-panel <<EOF
www-data ALL=(root) NOPASSWD: $HELPER
EOF
chmod 0440 /etc/sudoers.d/freenetly-panel
visudo -cf /etc/sudoers.d/freenetly-panel >/dev/null || die "The sudoers file is not valid."

log "Step 7b of 8: prepare BIND for DNS zones"
if command -v named >/dev/null 2>&1; then
    install -d -o root -g bind -m 0755 /etc/bind/freenetly/zones

    if [ ! -f /etc/bind/freenetly-zones.conf ]; then
        : > /etc/bind/freenetly-zones.conf
    fi
    chown root:bind /etc/bind/freenetly-zones.conf
    chmod 0644 /etc/bind/freenetly-zones.conf

    if ! grep -qF '/etc/bind/freenetly-zones.conf' /etc/bind/named.conf.local; then
        printf '\ninclude "/etc/bind/freenetly-zones.conf";\n' >> /etc/bind/named.conf.local
    fi

    # An earlier installer added a second options block here. BIND allows only
    # one, so remove it and set the values in named.conf.options instead.
    if grep -qF 'FreeNetly installer. The server answers' /etc/bind/named.conf.local; then
        awk '
            /FreeNetly installer\. The server answers/ { skip = 1 }
            skip && /^};$/ { skip = 0; next }
            ! skip { print }
        ' /etc/bind/named.conf.local > /etc/bind/named.conf.local.tmp
        mv /etc/bind/named.conf.local.tmp /etc/bind/named.conf.local
    fi

    if ! grep -qF 'FreeNetly: no open resolver' /etc/bind/named.conf.options; then
        cp /etc/bind/named.conf.options /etc/bind/named.conf.options.bak

        awk '
            /^options \{/ && ! added {
                print
                print "\t// FreeNetly: no open resolver."
                print "\tallow-recursion { localhost; };"
                print "\tallow-transfer { none; };"
                added = 1
                next
            }
            { print }
        ' /etc/bind/named.conf.options.bak > /etc/bind/named.conf.options

        if named-checkconf >/dev/null 2>&1; then
            rm -f /etc/bind/named.conf.options.bak
        else
            mv /etc/bind/named.conf.options.bak /etc/bind/named.conf.options
        fi
    fi

    if named-checkconf >/dev/null 2>&1; then
        systemctl enable bind9 >/dev/null 2>&1 || true
        systemctl restart bind9 >/dev/null 2>&1 || true
        info "BIND runs on port 53. Zone files are in /etc/bind/freenetly/zones."
    else
        info "BIND configuration is not valid. DNS zones stay off."
    fi
else
    info "BIND is not installed. DNS zones stay off."
fi

log "Step 7c of 8: prepare the mail server"
if command -v postconf >/dev/null 2>&1 && command -v dovecot >/dev/null 2>&1; then
    if ! getent group vmail >/dev/null; then
        groupadd -g 5000 vmail
    fi
    if ! id -u vmail >/dev/null 2>&1; then
        useradd -g vmail -u 5000 -d /var/mail/vhosts -m vmail
    fi
    install -d -o 5000 -g 5000 -m 0700 /var/mail/vhosts

    # Postfix and Dovecot need only to read the mail tables. Keep the full
    # panel database login out of their config files.
    MAIL_DB_USER="freenetly_mail"
    MAIL_DB_PASS="$(random_string 28)"
    mariadb <<SQL
CREATE USER IF NOT EXISTS '$MAIL_DB_USER'@'localhost' IDENTIFIED BY '$MAIL_DB_PASS';
ALTER USER '$MAIL_DB_USER'@'localhost' IDENTIFIED BY '$MAIL_DB_PASS';
GRANT SELECT ON \`$PANEL_DB\`.mailboxes TO '$MAIL_DB_USER'@'localhost';
GRANT SELECT ON \`$PANEL_DB\`.mail_aliases TO '$MAIL_DB_USER'@'localhost';
FLUSH PRIVILEGES;
SQL

    install -d -o root -g postfix -m 0750 /etc/postfix/freenetly

    cat > /etc/postfix/freenetly/domains.cf <<EOF
user = $MAIL_DB_USER
password = $MAIL_DB_PASS
hosts = 127.0.0.1
dbname = $PANEL_DB
query = SELECT 1 FROM (SELECT '%s' AS domain) AS d WHERE EXISTS (SELECT 1 FROM mailboxes WHERE SUBSTRING_INDEX(email, '@', -1) = d.domain AND active = 1 AND suspended = 0) OR EXISTS (SELECT 1 FROM mail_aliases WHERE SUBSTRING_INDEX(alias, '@', -1) = d.domain) LIMIT 1
EOF

    cat > /etc/postfix/freenetly/mailboxes.cf <<EOF
user = $MAIL_DB_USER
password = $MAIL_DB_PASS
hosts = 127.0.0.1
dbname = $PANEL_DB
query = SELECT CONCAT(SUBSTRING_INDEX(email, '@', -1), '/', SUBSTRING_INDEX(email, '@', 1), '/') FROM mailboxes WHERE email = '%s' AND active = 1 AND suspended = 0 LIMIT 1
EOF

    cat > /etc/postfix/freenetly/aliases.cf <<EOF
user = $MAIL_DB_USER
password = $MAIL_DB_PASS
hosts = 127.0.0.1
dbname = $PANEL_DB
query = SELECT destination FROM mail_aliases WHERE alias = '%s' LIMIT 1
EOF

    # Catch-all: an unknown address goes to the "@domain" row of its domain.
    cat > /etc/postfix/freenetly/catchall.cf <<EOF
user = $MAIL_DB_USER
password = $MAIL_DB_PASS
hosts = 127.0.0.1
dbname = $PANEL_DB
query = SELECT destination FROM mail_aliases WHERE alias = CONCAT('@', SUBSTRING_INDEX('%s', '@', -1)) LIMIT 1
EOF

    chown root:postfix /etc/postfix/freenetly/*.cf
    chmod 0640 /etc/postfix/freenetly/*.cf

    ALIAS_MAPS="mysql:/etc/postfix/freenetly/aliases.cf, mysql:/etc/postfix/freenetly/catchall.cf"
    if [ -f /etc/aliases ]; then
        ALIAS_MAPS="$ALIAS_MAPS, hash:/etc/aliases"
    fi
    postconf -e "virtual_mailbox_domains = mysql:/etc/postfix/freenetly/domains.cf"
    postconf -e "virtual_mailbox_maps = mysql:/etc/postfix/freenetly/mailboxes.cf"
    postconf -e "virtual_alias_maps = $ALIAS_MAPS"
    postconf -e "virtual_mailbox_base = /var/mail/vhosts"
    postconf -e "virtual_uid_maps = static:5000"
    postconf -e "virtual_gid_maps = static:5000"
    postconf -e "smtpd_sasl_type = dovecot"
    postconf -e "smtpd_sasl_path = private/auth"
    postconf -e "smtpd_recipient_restrictions = permit_sasl_authenticated, permit_mynetworks, reject_unauth_destination"
    postconf -M submission/inet="submission inet n - y - - smtpd"
    postconf -P "submission/inet/smtpd_sasl_auth_enable=yes"
    postconf -P "submission/inet/smtpd_tls_security_level=may"
    postconf -P "submission/inet/smtpd_recipient_restrictions=permit_sasl_authenticated,reject_unauth_destination"

    cat > /etc/dovecot/dovecot-sql.conf.ext <<EOF
driver = mysql
connect = host=127.0.0.1 dbname=$PANEL_DB user=$MAIL_DB_USER password=$MAIL_DB_PASS
default_pass_scheme = SHA512-CRYPT
password_query = SELECT email AS user, password FROM mailboxes WHERE email = '%u' AND active = 1 AND suspended = 0
user_query = SELECT CONCAT('maildir:/var/mail/vhosts/', SUBSTRING_INDEX(email, '@', -1), '/', SUBSTRING_INDEX(email, '@', 1)) AS mail, 5000 AS uid, 5000 AS gid, CONCAT('*:storage=', quota_mb, 'M') AS quota_rule FROM mailboxes WHERE email = '%u' AND active = 1 AND suspended = 0
EOF
    chown root:dovecot /etc/dovecot/dovecot-sql.conf.ext
    chmod 0640 /etc/dovecot/dovecot-sql.conf.ext

    cat > /etc/dovecot/conf.d/90-freenetly.conf <<'EOF'
mail_location = maildir:/var/mail/vhosts/%d/%n

passdb {
  driver = sql
  args = /etc/dovecot/dovecot-sql.conf.ext
}

userdb {
  driver = sql
  args = /etc/dovecot/dovecot-sql.conf.ext
}

protocol imap {
  mail_plugins = $mail_plugins quota
}

protocol pop3 {
  mail_plugins = $mail_plugins quota
}

plugin {
  quota = maildir:User quota
}

service auth {
  unix_listener /var/spool/postfix/private/auth {
    mode = 0660
    user = postfix
    group = postfix
  }
}
EOF

    # DKIM signing. The panel makes one key per domain and adds the record.
    if command -v opendkim >/dev/null 2>&1 && command -v opendkim-genkey >/dev/null 2>&1; then
        install -d -o opendkim -g opendkim -m 0750 /etc/opendkim/keys

        cat > /etc/opendkim.conf <<'EOF'
# Added by the FreeNetly installer.
Syslog yes
UMask 002
Mode sv
SubDomains no
Canonicalization relaxed/simple
Socket inet:12301@localhost
PidFile /run/opendkim/opendkim.pid
UserID opendkim
KeyTable /etc/opendkim/key.table
SigningTable refile:/etc/opendkim/signing.table
ExternalIgnoreList /etc/opendkim/trusted.hosts
InternalHosts /etc/opendkim/trusted.hosts
EOF

        touch /etc/opendkim/key.table /etc/opendkim/signing.table /etc/opendkim/trusted.hosts
        if ! grep -q '^127.0.0.1$' /etc/opendkim/trusted.hosts; then
            printf '127.0.0.1\n' >> /etc/opendkim/trusted.hosts
        fi
        chown opendkim:opendkim /etc/opendkim/key.table /etc/opendkim/signing.table /etc/opendkim/trusted.hosts
        chmod 0640 /etc/opendkim/key.table /etc/opendkim/signing.table /etc/opendkim/trusted.hosts

        postconf -e "smtpd_milters = inet:localhost:12301"
        postconf -e "non_smtpd_milters = inet:localhost:12301"
        postconf -e "milter_default_action = accept"

        systemctl enable opendkim >/dev/null 2>&1 || true
        systemctl restart opendkim >/dev/null 2>&1 \
            || info "opendkim did not start. Mail is signed only after it runs."
    else
        info "opendkim is not installed. DKIM signing stays off."
    fi

    # The helper writes the mail lookups and the Dovecot settings, adds the
    # IMAPS listener on port 993, then starts both services. It shows the
    # reason when a service does not start.
    if MAIL_REPAIR_OUTPUT="$("$HELPER" mail:repair 2>&1)"; then
        # The helper adds the mail list and routing lookups and the Sieve
        # filter settings to the Postfix and Dovecot files.
        "$HELPER" mail:refresh >/dev/null 2>&1 || true
        info "Postfix and Dovecot run. Mailboxes live in /var/mail/vhosts."
    else
        MAIL_REPAIR_REASON="$(printf '%s\n' "$MAIL_REPAIR_OUTPUT" | head -n 1)"
        info "The mail server did not start. Use Repair webmail on the Mail delivery page.${MAIL_REPAIR_REASON:+ $MAIL_REPAIR_REASON}"
    fi
else
    info "Postfix or Dovecot is not installed. E-mail stays off."
fi

log "Step 7d of 8: configure Roundcube webmail"
WEBMAIL_URL=""
if [ -f /var/lib/roundcube/public_html/index.php ] || [ -f /usr/share/roundcube/public_html/index.php ] || [ -f /usr/share/roundcube/index.php ] || [ -f /var/lib/roundcube/index.php ]; then
    if WEBMAIL_RESULT="$("$HELPER" webmail:install "$SERVER_IP" 2>/dev/null)"; then
        WEBMAIL_URL="$(printf '%s\n' "$WEBMAIL_RESULT" | head -n1)"
        if [ -n "$WEBMAIL_URL" ] && [ -z "$WEBMAIL_PREV" ]; then
            if grep -q '^PANEL_WEBMAIL_URL=' "$PANEL_DIR/.env"; then
                sed -i "s|^PANEL_WEBMAIL_URL=.*|PANEL_WEBMAIL_URL=\"$WEBMAIL_URL\"|" "$PANEL_DIR/.env"
            else
                printf '\nPANEL_WEBMAIL_URL="%s"\n' "$WEBMAIL_URL" >> "$PANEL_DIR/.env"
            fi
            chown www-data:www-data "$PANEL_DIR/.env"
            chmod 640 "$PANEL_DIR/.env"
        fi
        info "Roundcube webmail: $WEBMAIL_URL"
    else
        info "Roundcube is installed, but its webmail setup failed. Use the Webmail button on the Mail delivery page."
    fi
else
    info "Roundcube is not installed. Use the Webmail button on the Mail delivery page."
fi

log "Step 8 of 8: publish the panel and phpMyAdmin with Apache"

# phpMyAdmin: cookie login against MariaDB, own secret, writable temp dir.
a2disconf phpmyadmin >/dev/null 2>&1 || true
install -d -m 0755 /etc/phpmyadmin/conf.d
install -d -o www-data -g www-data -m 0700 /var/lib/phpmyadmin/tmp

BROWSER_SECRET="$(random_string 32)"
cat > /etc/phpmyadmin/conf.d/90-freenetly.php <<EOF
<?php
// Added by the FreeNetly installer.
\$cfg['blowfish_secret'] = '$BROWSER_SECRET';
\$cfg['TempDir'] = '/var/lib/phpmyadmin/tmp';
\$cfg['Servers'][1]['auth_type'] = 'cookie';
\$cfg['Servers'][1]['AllowNoPassword'] = false;

// Admin single sign-on with the panel database login.
\$cfg['Servers'][2]['auth_type'] = 'signon';
\$cfg['Servers'][2]['SignonSession'] = 'SignonSession';
\$cfg['Servers'][2]['SignonURL'] = '/phpmyadmin-signon';
\$cfg['Servers'][2]['LogoutURL'] = '$PANEL_URL_BASE/logout';
\$cfg['Servers'][2]['host'] = 'localhost';
\$cfg['Servers'][2]['port'] = '3306';
\$cfg['Servers'][2]['verbose'] = 'Panel databases';
\$cfg['Servers'][2]['AllowNoPassword'] = false;
EOF
chown root:www-data /etc/phpmyadmin/conf.d/90-freenetly.php
chmod 640 /etc/phpmyadmin/conf.d/90-freenetly.php

# Raise upload limits so imports of database dumps work.
for conf_dir in /etc/php/*/apache2/conf.d; do
    if [ -d "$conf_dir" ]; then
        cat > "$conf_dir/99-freenetly.ini" <<EOF
upload_max_filesize = 64M
post_max_size = 64M
memory_limit = 256M
EOF
    fi
done

PHPMYADMIN_INCLUDE=""
if [ -f /etc/phpmyadmin/apache.conf ]; then
    PHPMYADMIN_INCLUDE="    Include /etc/phpmyadmin/apache.conf"
else
    info "phpMyAdmin is not installed. The panel link will not work."
fi

for port in $PANEL_HTTP_PORT "$PANEL_PORT" "$PANEL_ADMIN_HTTP_PORT" "$PANEL_ADMIN_PORT"; do
    if ! grep -qE "^Listen[[:space:]]+$port$" /etc/apache2/ports.conf; then
        printf '\nListen %s\n' "$port" >> /etc/apache2/ports.conf
    fi
done

# Panel PHP-FPM pool. It runs as www-data, apart from the pools of the sites.
PANEL_POOL="/etc/php/$PHP_VER/fpm/pool.d/freenetly-panel.conf"
cat > "$PANEL_POOL" <<EOF
[freenetly-panel]
user = www-data
group = www-data
listen = /run/php/freenetly-panel.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = ondemand
pm.max_children = 10
pm.process_idle_timeout = 10s
php_admin_value[upload_max_filesize] = 32M
php_admin_value[post_max_size] = 32M
php_admin_value[memory_limit] = 256M
EOF
chmod 0644 "$PANEL_POOL"
systemctl enable "php$PHP_VER-fpm" >/dev/null 2>&1 || true
systemctl restart "php$PHP_VER-fpm"

# Self-signed certificate for the panel. Swap in a real certificate later.
install -d -m 0750 /etc/ssl/freenetly
if [ ! -f /etc/ssl/freenetly/panel.crt ] || [ ! -f /etc/ssl/freenetly/panel.key ]; then
    openssl req -x509 -newkey rsa:2048 -sha256 -nodes -days 825 \
        -keyout /etc/ssl/freenetly/panel.key \
        -out /etc/ssl/freenetly/panel.crt \
        -subj "/CN=$SERVER_IP" \
        -addext "subjectAltName=DNS:localhost,IP:$SERVER_IP" >/dev/null 2>&1
    chmod 0600 /etc/ssl/freenetly/panel.key
fi

# The mail server uses the panel certificate for IMAPS when it exists.
"$HELPER" mail:repair >/dev/null 2>&1 || true

cat > /etc/apache2/sites-available/freenetly-panel.conf <<EOF
<VirtualHost *:$PANEL_HTTP_PORT>
    ServerName $SERVER_IP
    RewriteEngine On
    RewriteCond %{HTTP_HOST} ^(.+):$PANEL_HTTP_PORT\$ [NC]
    RewriteRule ^ https://%1:$PANEL_PORT%{REQUEST_URI} [R=301,L]
    RewriteRule ^ https://%{HTTP_HOST}:$PANEL_PORT%{REQUEST_URI} [R=301,L]
</VirtualHost>

<VirtualHost *:$PANEL_PORT>
    ServerName $SERVER_IP
    DocumentRoot $PANEL_DIR/public

    SSLEngine on
    SSLCertificateFile /etc/ssl/freenetly/panel.crt
    SSLCertificateKeyFile /etc/ssl/freenetly/panel.key

    <Directory $PANEL_DIR/public>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    <FilesMatch \.php\$>
        SetHandler "proxy:unix:/run/php/freenetly-panel.sock|fcgi://localhost"
    </FilesMatch>

$PHPMYADMIN_INCLUDE

    # phpMyAdmin runs through the panel FPM pool. mod_php is off, so the
    # handler in phpMyAdmin's own apache.conf does nothing.
    <Directory /usr/share/phpmyadmin>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
        DirectoryIndex index.php

        <FilesMatch \.php\$>
            SetHandler "proxy:unix:/run/php/freenetly-panel.sock|fcgi://localhost"
        </FilesMatch>
    </Directory>

    ErrorLog \${APACHE_LOG_DIR}/freenetly-panel-error.log
    CustomLog \${APACHE_LOG_DIR}/freenetly-panel-access.log combined
</VirtualHost>

<VirtualHost *:$PANEL_ADMIN_HTTP_PORT>
    ServerName $SERVER_IP
    RewriteEngine On
    RewriteCond %{HTTP_HOST} ^(.+):$PANEL_ADMIN_HTTP_PORT\$ [NC]
    RewriteRule ^ https://%1:$PANEL_ADMIN_PORT%{REQUEST_URI} [R=301,L]
    RewriteRule ^ https://%{HTTP_HOST}:$PANEL_ADMIN_PORT%{REQUEST_URI} [R=301,L]
</VirtualHost>

<VirtualHost *:$PANEL_ADMIN_PORT>
    ServerName $SERVER_IP
    DocumentRoot $PANEL_DIR/public

    SSLEngine on
    SSLCertificateFile /etc/ssl/freenetly/panel.crt
    SSLCertificateKeyFile /etc/ssl/freenetly/panel.key

    <Directory $PANEL_DIR/public>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    <FilesMatch \.php\$>
        SetHandler "proxy:unix:/run/php/freenetly-panel.sock|fcgi://localhost"
    </FilesMatch>

$PHPMYADMIN_INCLUDE

    <Directory /usr/share/phpmyadmin>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
        DirectoryIndex index.php

        <FilesMatch \.php\$>
            SetHandler "proxy:unix:/run/php/freenetly-panel.sock|fcgi://localhost"
        </FilesMatch>
    </Directory>

    ErrorLog \${APACHE_LOG_DIR}/freenetly-panel-admin-error.log
    CustomLog \${APACHE_LOG_DIR}/freenetly-panel-admin-access.log combined
</VirtualHost>
EOF

a2ensite freenetly-panel >/dev/null

if ! apache2ctl configtest >/dev/null 2>&1; then
    apache2ctl configtest || true
    die "Apache rejected the panel configuration."
fi

systemctl restart apache2

# FTP: virtual-free setup with real system users. Only names in the userlist
# can log in, and each one is chrooted to its site folder.
touch /etc/vsftpd.userlist
chmod 0644 /etc/vsftpd.userlist
cat > /etc/vsftpd.conf <<'EOF'
listen=YES
listen_ipv6=NO
anonymous_enable=NO
local_enable=YES
write_enable=YES
local_umask=022
chroot_local_user=YES
allow_writeable_chroot=YES
pam_service_name=vsftpd
userlist_enable=YES
userlist_file=/etc/vsftpd.userlist
userlist_deny=NO
pasv_enable=YES
pasv_min_port=30000
pasv_max_port=30100
secure_chroot_dir=/var/run/vsftpd/empty
ssl_enable=YES
allow_anon_ssl=NO
force_local_logins_ssl=NO
force_local_data_ssl=NO
ssl_tlsv12=YES
require_ssl_reuse=NO
ssl_ciphers=HIGH
rsa_cert_file=/etc/ssl/freenetly/panel.crt
rsa_private_key_file=/etc/ssl/freenetly/panel.key
seccomp_sandbox=NO
EOF
# FTP users have the nologin shell and no home session. The default PAM stack
# can block the FTP session after login (pam_shells, pam_ecryptfs, pam_systemd),
# so use a small stack with pam_unix only. SSH stays blocked by the shell itself.
if [ -f /etc/pam.d/vsftpd ] && [ ! -f /etc/pam.d/vsftpd.panel-backup ]; then
    cp /etc/pam.d/vsftpd /etc/pam.d/vsftpd.panel-backup
fi
if [ -f /etc/pam.d/vsftpd ]; then
    printf 'auth required pam_unix.so\naccount required pam_unix.so\n' > /etc/pam.d/vsftpd
fi

systemctl enable --now vsftpd >/dev/null 2>&1 || true
systemctl restart vsftpd >/dev/null 2>&1 || info "vsftpd did not start. Check: systemctl status vsftpd"

# WP-CLI lets the panel install WordPress with one click.
if ! command -v wp >/dev/null 2>&1; then
    if curl -fsSL https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar \
        -o /usr/local/bin/wp; then
        chmod 0755 /usr/local/bin/wp
    else
        info "WP-CLI could not be downloaded. The WordPress button will not work."
    fi
fi

# Backups: the plan on the Backups page decides the time. The panel
# scheduler runs the plan every five minutes. The old fixed daily file is
# removed, so a backup cannot run twice.
install -d -o www-data -g www-data -m 0750 /var/backups/freenetly
touch /var/log/freenetly-backup.log
chown www-data:www-data /var/log/freenetly-backup.log
rm -f /etc/cron.d/freenetly-backup

# A worker runs the slow tasks: WordPress installs and panel updates.
cat > /etc/systemd/system/freenetly-queue.service <<EOF
[Unit]
Description=FreeNetly queue worker
After=network.target mariadb.service php$PHP_VER-fpm.service

[Service]
User=www-data
Group=www-data
Restart=always
RestartSec=5
WorkingDirectory=$PANEL_DIR
ExecStart=/usr/bin/php $PANEL_DIR/artisan queue:work --sleep=3 --tries=1 --timeout=1200 --max-time=3600

[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload >/dev/null 2>&1 || true
systemctl enable --now freenetly-queue >/dev/null 2>&1 || info "The queue worker did not start. Check: systemctl status freenetly-queue"

# The panel scheduler sends the alert check every hour.
cat > /etc/cron.d/freenetly-schedule <<EOF
* * * * * www-data php $PANEL_DIR/artisan schedule:run >> /var/log/freenetly-backup.log 2>&1
EOF
chmod 0644 /etc/cron.d/freenetly-schedule

# Keep the panel logs small. Apache rotates its own logs in its package
# rule, so these files are not in this list a second time.
cat > /etc/logrotate.d/freenetly-panel <<EOF
$PANEL_DIR/storage/logs/*.log /var/log/freenetly-auth.log /var/log/freenetly-backup.log {
    daily
    rotate 14
    compress
    missingok
    notifempty
    copytruncate
    su www-data www-data
}
EOF
cat >> /etc/logrotate.d/freenetly-panel <<EOF
/var/log/freenetly/cron-*.log {
    weekly
    rotate 8
    compress
    missingok
    notifempty
    copytruncate
    su root root
}
EOF
chmod 0644 /etc/logrotate.d/freenetly-panel

# Reload Apache after Let's Encrypt renews a certificate. A certificate that
# the panel asked for is copied to the panel file first.
install -d -m 0755 /etc/letsencrypt/renewal-hooks/deploy
cat > /etc/letsencrypt/renewal-hooks/deploy/reload-apache.sh <<'EOF'
#!/bin/sh
if [ -r /etc/freenetly/panel-letsencrypt ]; then
    live="$(cat /etc/freenetly/panel-letsencrypt)"
    if [ -r "$live/fullchain.pem" ] && [ -r "$live/privkey.pem" ]; then
        install -m 0644 "$live/fullchain.pem" /etc/ssl/freenetly/panel.crt
        install -m 0600 "$live/privkey.pem" /etc/ssl/freenetly/panel.key
    fi
fi
systemctl reload apache2
EOF
chmod 0755 /etc/letsencrypt/renewal-hooks/deploy/reload-apache.sh

# The timer renews the site certificates by itself. The deploy hook above
# copies a renewed panel certificate and reloads Apache.
systemctl enable --now certbot.timer >/dev/null 2>&1 || info "The certbot timer did not start. Check: systemctl status certbot.timer"

# Try a trusted certificate for the user panel (2083) and the WHM panel (2087).
# One certificate covers both ports. The installer uses --panel-host when it is
# given, or the server host name when its A record points to this server. When
# the request fails, the self-signed certificate stays in place.
PANEL_SSL_HOST_TRIED="$PANEL_SSL_HOST_CHOSEN"
if [ -z "$PANEL_SSL_HOST_TRIED" ]; then
    CANDIDATE_HOST="$(hostname -f 2>/dev/null || true)"
    case "$CANDIDATE_HOST" in
        *.*) ;;
        *) CANDIDATE_HOST="" ;;
    esac
    case "$CANDIDATE_HOST" in
        *.local|*.localdomain|*.internal|*.localhost|*.test|*.invalid|*.example) CANDIDATE_HOST="" ;;
    esac
    PANEL_SSL_HOST_TRIED="$CANDIDATE_HOST"
fi

if [ -n "$PANEL_SSL_HOST_TRIED" ]; then
    PANEL_SSL_HOST_TRIED="$(printf '%s' "$PANEL_SSL_HOST_TRIED" | tr '[:upper:]' '[:lower:]')"

    if [[ ! "$PANEL_SSL_HOST_TRIED" =~ ^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$ ]]; then
        info "The panel host name is not valid: $PANEL_SSL_HOST_TRIED"
    elif ! getent ahostsv4 "$PANEL_SSL_HOST_TRIED" 2>/dev/null | awk '{print $1}' | sort -u | grep -qx "$SERVER_IP"; then
        info "Panel SSL: $PANEL_SSL_HOST_TRIED does not point to $SERVER_IP yet. The panel keeps its self-signed certificate. Add a DNS A record, then use the Panel certificate page in WHM."
    else
        PANEL_SSL_EMAIL="$CONTACT_EMAIL"
        case "$PANEL_SSL_EMAIL" in
            ''|*@*.local|*@*.localhost|*@*.test|*@*.invalid|*@*.example) PANEL_SSL_EMAIL="admin@$PANEL_SSL_HOST_TRIED" ;;
        esac

        if PANEL_SSL_RESULT="$("$HELPER" panel:cert-letsencrypt "$PANEL_SSL_HOST_TRIED" "$PANEL_SSL_EMAIL" 2>&1)"; then
            info "Trusted certificate installed for $PANEL_SSL_HOST_TRIED. The user panel (port $PANEL_PORT) and WHM (port $PANEL_ADMIN_PORT) use it."
        else
            info "No trusted certificate for the panel yet. It keeps its self-signed certificate. Use the Panel certificate page in WHM to try again."
            info "${PANEL_SSL_RESULT:-The certificate request failed.}"
        fi
    fi
else
    info "No panel host name points to this server. The panel keeps its self-signed certificate. Use the Panel certificate page in WHM to add a trusted one."
fi

# The page a site shows when its account is over the monthly bandwidth limit.
install -d -o www-data -g www-data -m 0755 /var/www/freenetly-bandwidth
if [ ! -f /var/www/freenetly-bandwidth/index.html ]; then
    cat > /var/www/freenetly-bandwidth/index.html <<'EOF'
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>Bandwidth limit</title>
<style>
body{font-family:system-ui,sans-serif;margin:12vh auto;max-width:34rem;padding:0 1.5rem;color:#1f2933;line-height:1.6}
h1{font-size:1.5rem}
</style></head>
<body>
<h1>This site is over its bandwidth limit</h1>
<p>The account used all the bandwidth of its hosting package for this month.</p>
<p>The site opens again at the start of the next month. Contact the site owner to raise the limit.</p>
</body>
</html>
EOF
    chmod 0644 /var/www/freenetly-bandwidth/index.html
fi

# Per-site PHP settings. Only the helper writes these files.
install -d -o root -g root -m 0755 /etc/freenetly/php-settings

# Per-site PHP selector and custom extension settings. The helper writes
# one private PHP-FPM service for a site that selects its own extensions.
install -d -o root -g root -m 0755 /etc/freenetly/php
install -d -o root -g root -m 0755 /var/log/freenetly

# Per-site Apache rules: redirects, blocked addresses and error pages.
install -d -o root -g root -m 0755 /etc/freenetly/site-extra

# Per-site web attack filter, mail protection and autoresponder files.
install -d -o root -g root -m 0755 /etc/freenetly/site-waf
install -d -o root -g root -m 0755 /etc/freenetly/mail-protection
install -d -o root -g root -m 0755 /etc/freenetly/autoresponders

# A Let's Encrypt challenge is answered from this folder on port 80. The
# helper adds the vhost when an admin asks for a panel certificate.
install -d -o www-data -g www-data -m 0755 /var/www/freenetly-acme

# Failed panel logins. fail2ban reads this file and blocks the address.
touch /var/log/freenetly-auth.log
chown www-data:www-data /var/log/freenetly-auth.log
chmod 0640 /var/log/freenetly-auth.log

# The WHM firewall page uses ufw. The firewall stays off until an admin turns
# it on in the panel, so the installer does not change the current rules.
if ! command -v ufw >/dev/null 2>&1; then
    DEBIAN_FRONTEND=noninteractive apt-get install -y -q ufw >/dev/null 2>&1 \
        || info "ufw is not installed. The firewall page shows a message."
fi

# The ban page uses fail2ban. It reads the SSH log and blocks bad logins.
if ! command -v fail2ban-client >/dev/null 2>&1; then
    DEBIAN_FRONTEND=noninteractive apt-get install -y -q fail2ban >/dev/null 2>&1 \
        || info "fail2ban is not installed. The ban page shows a message."
fi

if command -v fail2ban-client >/dev/null 2>&1; then
    cat > /etc/fail2ban/filter.d/freenetly-panel.conf <<'EOF'
# Failed logins of the FreeNetly panel. The panel writes the file.
[Definition]
datepattern = ^%%Y-%%m-%%d %%H:%%M:%%S
failregex = Failed panel login from <HOST>
ignoreregex =
EOF
    chmod 0644 /etc/fail2ban/filter.d/freenetly-panel.conf

    # Add one jail file. An existing jail.local stays as the owner wrote it.
    install -d -m 0755 /etc/fail2ban/jail.d
    cat > /etc/fail2ban/jail.d/freenetly.local <<'EOF'
[sshd]
enabled = true

[freenetly-panel]
enabled = true
filter = freenetly-panel
logpath = /var/log/freenetly-auth.log
maxretry = 5
findtime = 10m
bantime = 1h
EOF
    chmod 0644 /etc/fail2ban/jail.d/freenetly.local
    systemctl enable fail2ban >/dev/null 2>&1 || true
    systemctl restart fail2ban >/dev/null 2>&1 || info "fail2ban did not start. Check: systemctl status fail2ban"
fi

if command -v ufw >/dev/null 2>&1 && ufw status 2>/dev/null | grep -q "Status: active"; then
    ufw allow 80/tcp >/dev/null
    ufw allow 443/tcp >/dev/null
    for port in $PANEL_HTTP_PORT "$PANEL_PORT" "$PANEL_ADMIN_HTTP_PORT" "$PANEL_ADMIN_PORT"; do
        ufw allow "$port"/tcp >/dev/null
    done
    ufw allow 21/tcp >/dev/null
    ufw allow 30000:30100/tcp >/dev/null
fi

runuser -u www-data -- php "$PANEL_DIR/artisan" optimize >/dev/null
systemctl restart freenetly-queue >/dev/null 2>&1 || true
runuser -u www-data -- php "$PANEL_DIR/artisan" queue:restart >/dev/null 2>&1 || true

WEBMAIL_SHOWN="${WEBMAIL_URL:-$WEBMAIL_PREV}"
PANEL_CERT_HOST=""
if [ -r /etc/freenetly/panel-letsencrypt ]; then
    PANEL_CERT_HOST="$(basename "$(cat /etc/freenetly/panel-letsencrypt)")"
fi

umask 077
cat > "$CREDENTIALS_FILE" <<EOF
FreeNetly control panel
User panel:       https://$SERVER_IP:$PANEL_PORT
Admin panel:      https://$SERVER_IP:$PANEL_ADMIN_PORT
phpMyAdmin:       https://$SERVER_IP:$PANEL_PORT/phpmyadmin
Webmail:          ${WEBMAIL_SHOWN:-not installed}
Panel login:      server username ($INSTALL_USER or root) and server password
Contact email:    $CONTACT_EMAIL

Panel database:   $PANEL_DB
Panel DB user:    $PANEL_DB_USER
Panel DB password: $PANEL_DB_PASS
EOF
umask 022

if [ -n "$PANEL_CERT_HOST" ]; then
    PANEL_CERT_LINE="Let's Encrypt for $PANEL_CERT_HOST on both panel ports"
else
    PANEL_CERT_LINE="self-signed (the browser shows a warning). Use the Panel certificate page in WHM to add a trusted one."
fi

log "Done"
cat <<EOF

  FreeNetly control panel is installed.

  User panel:  https://$SERVER_IP:$PANEL_PORT
  Admin panel: https://$SERVER_IP:$PANEL_ADMIN_PORT
  phpMyAdmin:  https://$SERVER_IP:$PANEL_PORT/phpmyadmin
  Webmail:     ${WEBMAIL_SHOWN:-not installed}
  Login:       $INSTALL_USER (or root)
  Password:    your server password

  Panel certificate: $PANEL_CERT_LINE

  These values are also saved in $CREDENTIALS_FILE (root only).

  Next steps:
    - Point your domains to this server, then add them in the panel.
    - Log in to phpMyAdmin with a database user from the panel.
    - A full backup follows the plan on the Backups page (default: every day at 02:30).
    - Point the panel to a trusted certificate before you open it to the internet.
    - Install updates with: apt-get update && apt-get upgrade

EOF

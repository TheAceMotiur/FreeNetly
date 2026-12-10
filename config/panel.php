<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Panel identity
    |--------------------------------------------------------------------------
    */

    'version' => '1.2.0',

    /*
    |--------------------------------------------------------------------------
    | PHP versions offered for websites
    |--------------------------------------------------------------------------
    */

    'php_versions' => ['8.1', '8.2', '8.3', '8.4'],

    /*
    |--------------------------------------------------------------------------
    | Database charsets offered when provisioning
    |--------------------------------------------------------------------------
    */

    'database_charsets' => ['utf8mb4', 'utf8mb3', 'latin1'],

    /*
    |--------------------------------------------------------------------------
    | Account quotas shown on the dashboard
    |--------------------------------------------------------------------------
    */

    'limits' => [
        'disk_mb' => 10240,
        'bandwidth_mb' => 10240,
        'websites' => 10,
        'emails' => 25,
        'mailboxes' => 25,
        'ftp_accounts' => 10,
        'databases' => 20,
        'inodes' => 100000,
        'reseller_accounts' => 25,
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit trail
    |--------------------------------------------------------------------------
    |
    | The panel keeps every change. Entries older than retention_days are
    | removed by php artisan activity:prune, which runs on the schedule.
    */

    'activity' => [
        'retention_days' => 180,
    ],

    /*
    |--------------------------------------------------------------------------
    | Site logs and certificates
    |--------------------------------------------------------------------------
    |
    | The log viewer reads <log_directory>/<domain>.error.log, then the access
    | log, then storage/logs/sites/<domain>.log. The SSL panel reads the
    | certificate the virtual host points at.
    */

    'logs' => [
        'directory' => env('PANEL_LOG_DIRECTORY', '/var/log/nginx'),
    ],

    'ssl' => [
        'directory' => env('PANEL_SSL_DIRECTORY', '/etc/letsencrypt/live'),
    ],

    /*
    |--------------------------------------------------------------------------
    | DNS, mail, certificates, files and apps
    |--------------------------------------------------------------------------
    |
    | The panel writes the files these tools need into storage, then queues one
    | host task to copy and reload. Set PANEL_DNS_DIRECTORY and the mail paths to
    | the real service paths on a host with BIND, Postfix and Dovecot.
    */

    'dns' => [
        'directory' => env('PANEL_DNS_DIRECTORY', '/etc/bind/zones'),
        'zone_file' => 'app/private/dns',
        'reload' => 'rndc reload',
        'secondaries' => array_values(array_filter(explode(',', (string) env('PANEL_DNS_SECONDARIES', '')))),
        'named_conf' => env('PANEL_DNS_NAMED_CONF', '/etc/bind/named.conf.local'),
        'sign' => 'dnssec-signzone',
    ],

    'mail' => [
        'webmail_url' => env('PANEL_WEBMAIL_URL', ''),
        'queue_alert' => (int) env('PANEL_MAIL_QUEUE_ALERT', 50),
        'quota_warn_percent' => (int) env('PANEL_MAIL_QUOTA_WARN', 90),
        'directory' => 'app/private/mail',
        'quarantine' => 'app/private/mail/quarantine',
        'virtual_map' => '/etc/postfix/virtual_mailbox_maps',
        'dovecot_passwd' => '/etc/dovecot/users',
        'dkim_directory' => '/etc/opendkim/keys',
        'reload' => 'postmap /etc/postfix/virtual_mailbox_maps && systemctl reload postfix dovecot',
    ],

    'acme' => [
        'binary' => env('PANEL_ACME_BINARY', 'certbot'),
        'renew_before_days' => 30,
        'email' => env('PANEL_ACME_EMAIL'),
    ],

    'files' => [
        'max_upload_mb' => 20,
        'root' => 'app/private/sites',
    ],

    'apps' => [
        'wordpress' => [
            'label' => 'WordPress',
            'version' => '6.x',
            'database' => true,
            'admin_url' => '/wp-admin/',
            'command' => 'wp core download --path=%path% && wp config create --path=%path% --dbname=%database% --dbuser=%username% --dbpass=%password% --dbhost=127.0.0.1 && wp core install --path=%path% --url=https://%domain% --title=%domain% --admin_user=admin --admin_password=%password% --admin_email=admin@%domain%',
        ],
        'joomla' => [
            'label' => 'Joomla',
            'version' => '5.x',
            'database' => true,
            'admin_url' => '/administrator/',
            'command' => 'curl -fsSL "https://downloads.joomla.org/cms/joomla5/latest?format=zip" -o /tmp/joomla.zip && unzip -q -o /tmp/joomla.zip -d %path%',
        ],
        'drupal' => [
            'label' => 'Drupal',
            'version' => '11.x',
            'database' => true,
            'admin_url' => '/user/login',
            'command' => 'composer create-project drupal/recommended-project %path% --no-interaction',
        ],
        'laravel' => [
            'label' => 'Laravel',
            'version' => '12.x',
            'database' => true,
            'admin_url' => '/',
            'command' => 'composer create-project laravel/laravel %path% --no-interaction',
        ],
        'nextcloud' => [
            'label' => 'Nextcloud',
            'version' => 'latest',
            'database' => true,
            'admin_url' => '/index.php/login',
            'command' => 'curl -fsSL https://download.nextcloud.com/server/releases/latest.zip -o /tmp/nextcloud.zip && unzip -q -o /tmp/nextcloud.zip -d /tmp/nextcloud && cp -R /tmp/nextcloud/nextcloud/. %path%/',
        ],
        'phpmyadmin' => [
            'label' => 'phpMyAdmin',
            'version' => '5.x',
            'database' => false,
            'admin_url' => '/',
            'command' => 'curl -fsSL https://files.phpmyadmin.net/phpMyAdmin/latest/phpMyAdmin-latest-all-languages.zip -o /tmp/pma.zip && unzip -q -o /tmp/pma.zip -d /tmp/pma && cp -R /tmp/pma/phpMyAdmin-*-all-languages/. %path%/ && rm -rf /tmp/pma /tmp/pma.zip',
        ],
    ],

    'whmcs' => [
        'directory' => 'app/private/whmcs',
    ],

    /*
    |--------------------------------------------------------------------------
    | Panel mail
    |--------------------------------------------------------------------------
    |
    | Welcome notes, password links and limit warnings use the normal Laravel
    | mailer. Turn notifications off to keep the panel silent.
    */

    'notifications' => [
        'mail' => (bool) env('PANEL_MAIL_NOTIFICATIONS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Sign-in protection
    |--------------------------------------------------------------------------
    |
    | After max_attempts failures one address is stopped for block_minutes.
    | The password rule applies to the panel, the API and setup links.
    */

    'security' => [
        'max_attempts' => (int) env('PANEL_LOGIN_MAX_ATTEMPTS', 5),
        'block_minutes' => (int) env('PANEL_LOGIN_BLOCK_MINUTES', 15),
        'min_password' => (int) env('PANEL_MIN_PASSWORD', 8),
        'password_policy' => (bool) env('PANEL_PASSWORD_POLICY', true),
        'force_admin_2fa' => (bool) env('PANEL_FORCE_ADMIN_2FA', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Host task worker
    |--------------------------------------------------------------------------
    |
    | Watches the queue and runs it as root. php artisan panel:host-worker
    | installs it as a systemd timer, or as a cron file where systemd is absent.
    */

    'worker' => [
        'service' => 'freenetly-worker',
        'unit_directory' => '/etc/systemd/system',
        'cron_file' => '/etc/cron.d/freenetly',
    ],

    'usage' => [
        'access_logs' => env('PANEL_ACCESS_LOG_DIRECTORY', '/var/log/nginx'),
        'history_days' => 90,
    ],

    /*
    |--------------------------------------------------------------------------
    | Website backups
    |--------------------------------------------------------------------------
    |
    | Relative to storage_path(). Each site keeps its own folder.
    */

    'backups' => [
        'directory' => 'app/private/backups',
        'drill_directory' => 'app/private/backups/drill',
    ],

    /*
    |--------------------------------------------------------------------------
    | Database hand-off
    |--------------------------------------------------------------------------
    |
    | The URL of phpMyAdmin when it is installed. It must accept the one-time
    | freenetly_token value that the panel adds to the link.
    */

    'database_tools' => [
        'phpmyadmin_url' => env('PANEL_PHPMYADMIN_URL', '/phpmyadmin'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Address pool
    |--------------------------------------------------------------------------
    |
    | Extra IPv4 and IPv6 addresses an administrator can give to a site.
    */

    'network' => [
        'ipv4' => array_values(array_filter(explode(',', (string) env('PANEL_IPV4_POOL', '')))),
        'ipv6' => array_values(array_filter(explode(',', (string) env('PANEL_IPV6_POOL', '')))),
    ],

    /*
    |--------------------------------------------------------------------------
    | One-click installer
    |--------------------------------------------------------------------------
    |
    | There is one stack: Nginx terminates traffic in front and proxies to
    | Apache behind it, so .htaccess and mod_rewrite keep working while Nginx
    | handles TLS and compression. Installing it once is all the panel needs.
    |
    | apply_to_host: when the panel runs as root on Linux it installs the
    | packages, writes the web server files, tests them and reloads the
    | services. When that is not possible it records every command as pending
    | for an administrator instead of pretending it ran.
    |
    */

    /*
    | Host task queue
    |--------------------------------------------------------------------------
    |
    | A task that keeps failing stops after max_attempts tries. An
    | administrator can retry it from the host task page, which sets the count
    | back to zero.
    |
    */

    'host' => [
        'max_attempts' => (int) env('PANEL_HOST_MAX_ATTEMPTS', 5),
        'stale_hours' => (int) env('PANEL_HOST_STALE_HOURS', 1),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cron job results
    |--------------------------------------------------------------------------
    |
    | Each crontab line writes its exit code and last output to a file in the
    | home folder of the account. panel:cron-collect reads those files and
    | stores one run per line. The paths are on the host, not in the panel.
    */

    'cron' => [
        'home' => env('PANEL_HOME_ROOT', '/home'),
        'results' => '.panel-cron',
    ],

    /*
    |--------------------------------------------------------------------------
    | Preview, uptime and the monthly note
    |--------------------------------------------------------------------------
    |
    | preview.host: the panel domain that points at this server. A preview link
    | gets the form <token>.<preview.host> and works before the site's own DNS.
    | uptime: the panel opens every site and stores the answer. digest: one
    | monthly note per account.
    */

    'preview' => [
        'host' => env('PANEL_PREVIEW_HOST', ''),
    ],

    'uptime' => [
        'enabled' => (bool) env('PANEL_UPTIME', true),
        'timeout' => (int) env('PANEL_UPTIME_TIMEOUT', 8),
    ],

    'digest' => [
        'enabled' => (bool) env('PANEL_USAGE_DIGEST', true),
    ],

    'installer' => [
        'token_file' => 'panel-install.token',
        'minimum_free_mb' => 1024,
        'apply_to_host' => (bool) env('PANEL_APPLY_TO_HOST', true),
    ],

    'stack' => [
        /*
         | Nginx owns the public ports; Apache listens on loopback only, so the
         | backend port is never reachable from outside TLS.
         */
        'ports' => [
            'http' => 80,
            'https' => 443,
        ],

        'components' => [
            'nginx' => [
                'label' => 'Nginx (front)',
                'icon' => 'server',
                'version' => 'Nginx 1.27.4',
                'package' => 'nginx',
                'binaries' => ['nginx'],
                'paths' => [],
                'service' => 'nginx',
                'size_mb' => 5,
                'port' => 80,
            ],
            'apache' => [
                'label' => 'Apache (backend)',
                'icon' => 'server',
                'version' => 'Apache 2.4.62',
                'package' => 'apache2',
                'binaries' => ['apache2', 'httpd', 'apachectl'],
                'paths' => [],
                'service' => 'apache2',
                'size_mb' => 25,
                'port' => 8080,
            ],
            'database' => [
                'label' => 'Database',
                'icon' => 'database',
                'version' => 'MySQL 8.4',
                'package' => 'mysql-server',
                'binaries' => ['mysqld', 'mariadbd'],
                'paths' => [],
                'service' => 'mysql',
                'size_mb' => 400,
                'port' => 3306,
            ],
            'php' => [
                'label' => 'PHP-FPM',
                'icon' => 'code',
                'version' => 'PHP 8.4',
                'package' => 'php8.4-fpm',
                'binaries' => ['php-fpm', 'php'],
                'paths' => [],
                'service' => 'php8.4-fpm',
                'size_mb' => 60,
                'port' => null,
            ],
            'ftp' => [
                'label' => 'FTP server',
                'icon' => 'folder',
                'version' => 'Pure-FTPd 1.0.51',
                'package' => 'pure-ftpd',
                'binaries' => ['pure-ftpd', 'pure-ftp'],
                'paths' => [],
                'service' => 'pure-ftpd',
                'size_mb' => 5,
                'port' => 21,
            ],
            'phpmyadmin' => [
                'label' => 'phpMyAdmin',
                'icon' => 'hdd',
                'version' => 'phpMyAdmin 5.2.2',
                'package' => 'phpmyadmin',
                'binaries' => [],
                'paths' => ['/usr/share/phpmyadmin/index.php'],
                'service' => null,
                'size_mb' => 45,
                'port' => null,
            ],
            'mail' => [
                'label' => 'Mail server',
                'icon' => 'mail',
                'version' => 'Postfix + Dovecot',
                'package' => 'postfix dovecot-core',
                'binaries' => ['postfix', 'exim'],
                'paths' => [],
                'service' => ['postfix', 'dovecot'],
                'size_mb' => 70,
                'port' => 25,
            ],
            'dns' => [
                'label' => 'DNS server',
                'icon' => 'globe',
                'version' => 'BIND 9.20',
                'package' => 'bind9',
                'binaries' => ['named', 'pdns_server'],
                'paths' => [],
                'service' => 'bind9',
                'size_mb' => 35,
                'port' => 53,
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Services detected on the host
    |--------------------------------------------------------------------------
    |
    | The panel looks for these binaries on the PATH to report which hosting
    | services are actually present on the machine it runs on.
    |
    */

    'services' => [
        ['key' => 'apache', 'label' => 'Apache HTTP Server', 'category' => 'Web server', 'binaries' => ['apache2', 'httpd', 'apachectl']],
        ['key' => 'nginx', 'label' => 'Nginx', 'category' => 'Web server', 'binaries' => ['nginx']],
        ['key' => 'openlitespeed', 'label' => 'OpenLiteSpeed', 'category' => 'Web server', 'binaries' => ['openlitespeed', 'lshttpd', 'lswsctrl']],
        ['key' => 'lighttpd', 'label' => 'Lighttpd', 'category' => 'Web server', 'binaries' => ['lighttpd']],
        ['key' => 'mysql', 'label' => 'MySQL', 'category' => 'Database', 'binaries' => ['mysqld', 'mysql']],
        ['key' => 'mariadb', 'label' => 'MariaDB', 'category' => 'Database', 'binaries' => ['mariadbd', 'mariadb']],
        ['key' => 'postfix', 'label' => 'Postfix (SMTP)', 'category' => 'Mail', 'binaries' => ['postfix']],
        ['key' => 'dovecot', 'label' => 'Dovecot (IMAP/POP3)', 'category' => 'Mail', 'binaries' => ['dovecot']],
        ['key' => 'pure-ftpd', 'label' => 'Pure-FTPd', 'category' => 'FTP', 'binaries' => ['pure-ftpd', 'pure-ftp']],
        ['key' => 'vsftpd', 'label' => 'vsftpd', 'category' => 'FTP', 'binaries' => ['vsftpd']],
        ['key' => 'openssh', 'label' => 'OpenSSH (SFTP)', 'category' => 'FTP', 'binaries' => ['sshd', 'ssh']],
    ],
];

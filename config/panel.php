<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Privileged helper
    |--------------------------------------------------------------------------
    |
    | The panel runs as www-data. Every change that needs root goes through
    | this one script. See deploy/freenetly-helper and the sudoers rule that
    | install.sh writes.
    |
    */

    'helper' => env('PANEL_HELPER', '/usr/local/sbin/freenetly-helper'),

    'version' => '1.50.0',

    /*
    | The source the panel downloads its updates from. install.sh writes both
    | values. An empty name turns the remote update part of the update page off.
    */
    'repo' => env('PANEL_REPO', 'TheAceMotiur/FreeNetly'),
    'ref' => env('PANEL_REF', 'main'),

    /*
    | Read-only token for a private source. install.sh writes it when you
    | pass --token= or PANEL_TOKEN. Empty keeps the download public.
    */
    'token' => env('PANEL_TOKEN', ''),

    /*
    | Where the panel update action copies the new files from. install.sh
    | sets this to the folder it was run from. When the panel downloads the
    | files, this folder is not needed.
    */
    'update_source' => env('PANEL_UPDATE_SOURCE', ''),

    /*
    |--------------------------------------------------------------------------
    | Ports
    |--------------------------------------------------------------------------
    |
    | The user panel and the admin panel listen on their own HTTPS ports,
    | like cPanel (2083) and WHM (2087). Ports are enforced only when the
    | installer sets PANEL_ENFORCE_PORTS=true.
    |
    */

    'port' => (int) env('PANEL_PORT', 2083),
    'admin_port' => (int) env('PANEL_ADMIN_PORT', 2087),
    'http_port' => (int) env('PANEL_HTTP_PORT', 2082),
    'admin_http_port' => (int) env('PANEL_ADMIN_HTTP_PORT', 2086),
    'enforce_ports' => (bool) env('PANEL_ENFORCE_PORTS', false),

    /*
    | Addresses that may open the admin panel. Empty allows every address.
    */
    'admin_ips' => env('PANEL_ADMIN_IPS', ''),

    /*
    | The server user that the installer ran as. It can log in with the
    | server password. Root and sudo users can log in too.
    */
    'admin_user' => env('PANEL_ADMIN_USER', 'root'),

    /*
    | Set this to true when a proxy ends HTTPS and the panel still builds
    | http links. Then every generated link and redirect uses https and the
    | host of APP_URL. Set APP_URL to the public address of the panel.
    */
    'force_https' => (bool) env('PANEL_FORCE_HTTPS', false),

    /*
    | The reverse proxies the panel may trust. "*" trusts every proxy, a
    | comma separated list trusts only those addresses. Empty trusts none.
    | A proxy must be listed before the panel shows the real visitor address.
    */
    'trusted_proxies' => env('PANEL_TRUSTED_PROXIES', ''),

    /*
    | The public address of the panel when a tunnel or a proxy rewrites the
    | Host header, for example https://panel.example.com. Empty uses the
    | address of the request.
    */
    'public_url' => env('PANEL_PUBLIC_URL', ''),

    /*
    | Old activity rows leave after this many days. The schedule runs the
    | panel:activity-prune command each day.
    */
    'activity_keep_days' => (int) env('PANEL_ACTIVITY_KEEP_DAYS', 90),

    /*
    | Turn every alert off. False hides the alert box in the panel and stops
    | the alert e-mail and webhook.
    */
    'alerts' => (bool) env('PANEL_ALERTS', true),

    /*
    | Where the alert check sends its message. Empty sends no e-mail.
    */
    'alert_email' => env('PANEL_ALERT_EMAIL', ''),

    /*
    | Send new account owner alerts to the account e-mail address too.
    */
    'owner_alerts_mail' => (bool) env('PANEL_OWNER_ALERTS_MAIL', false),

    /*
    | A URL that receives the alert list as JSON, for example a chat webhook.
    */
    'webhook_url' => env('PANEL_WEBHOOK_URL', ''),
    'panel_certificate' => env('PANEL_CERTIFICATE', '/etc/ssl/freenetly/panel.crt'),

    /*
    | Sign in again after this many minutes without a click. Zero turns the
    | idle check off.
    */
    'session_minutes' => (int) env('PANEL_SESSION_MINUTES', 30),

    /*
    | Set by the SeparatePanelSession middleware at request time. True when
    | the request is on the admin port, which has its own session cookie.
    */
    'admin_session' => false,

    /*
    | Failed panel logins are written here. fail2ban reads this file and
    | blocks the address after 5 tries.
    */
    'auth_log' => env('PANEL_AUTH_LOG', '/var/log/freenetly-auth.log'),

    /*
    | Old backups are removed after this many days. Zero keeps every file.
    */
    'backup_keep_days' => (int) env('PANEL_BACKUP_KEEP_DAYS', 14),

    /*
    | The address of a webmail page, for example https://mail.example.com.
    | Empty hides the link on the E-mail page.
    */
    'webmail_url' => env('PANEL_WEBMAIL_URL', ''),

    /*
    | Extra Apache rules for each site. Only the helper writes these files.
    */
    'site_extra_dir' => env('PANEL_SITE_EXTRA_DIR', '/etc/freenetly/site-extra'),

    /*
    |--------------------------------------------------------------------------
    | Websites
    |--------------------------------------------------------------------------
    */

    'web_root' => env('PANEL_WEB_ROOT', '/var/www'),
    'document_root' => 'public_html',
    'sites_available' => env('PANEL_SITES_AVAILABLE', '/etc/apache2/sites-available'),
    'sites_enabled' => env('PANEL_SITES_ENABLED', '/etc/apache2/sites-enabled'),
    'default_php' => env('PANEL_DEFAULT_PHP', '8.3'),
    'php_versions_glob' => '/etc/php/*/fpm/php-fpm.conf',
    'php_mods_root' => env('PANEL_PHP_MODS_ROOT', '/etc/php'),

    /*
    |--------------------------------------------------------------------------
    | HTTPS
    |--------------------------------------------------------------------------
    |
    | The certificate authority email for Let's Encrypt requests.
    |
    */

    'acme_email' => env('PANEL_ACME_EMAIL', ''),

    /*
    |--------------------------------------------------------------------------
    | Backups
    |--------------------------------------------------------------------------
    */

    'backup_dir' => env('PANEL_BACKUP_DIR', '/var/backups/freenetly'),

    /*
    | A command that copies each new backup to another place. {file} becomes
    | the backup path, for example: rclone copy {file} remote:freenetly
    */
    'offsite_command' => env('PANEL_OFFSITE_CMD', ''),

    /*
    |--------------------------------------------------------------------------
    | Packages
    |--------------------------------------------------------------------------
    |
    | The same catalog file the helper checks before it runs apt.
    |
    */

    'package_catalog' => env('PANEL_PACKAGE_CATALOG', '/usr/local/share/freenetly/packages.conf'),

    /*
    |--------------------------------------------------------------------------
    | phpMyAdmin
    |--------------------------------------------------------------------------
    |
    | The sidebar link is shown only when this file exists. install.sh
    | installs the package and adds the Apache alias for /phpmyadmin.
    |
    */

    'phpmyadmin_index' => env('PANEL_PHPMYADMIN_INDEX', '/usr/share/phpmyadmin/index.php'),

    /*
    |--------------------------------------------------------------------------
    | MariaDB
    |--------------------------------------------------------------------------
    */

    'database_connection' => env('PANEL_DB_CONNECTION', 'mysql'),

    /*
    |--------------------------------------------------------------------------
    | DNS
    |--------------------------------------------------------------------------
    |
    | The address that new zones point to, and the way the helper finds BIND.
    | install.sh sets PANEL_DNS_IP to the main address of the server.
    */

    'dns_ip' => env('PANEL_DNS_IP', ''),

    /*
    |--------------------------------------------------------------------------
    | License
    |--------------------------------------------------------------------------
    |
    | The panel checks its license with the FreeNetly billing app at
    | https://freenetly.com. The license key can also be saved on the
    | License page. This value is the first start value.
    |
    */

    'license_key' => env('PANEL_LICENSE_KEY', ''),

    /*
    | When this is true, the panel needs an active license. Without one,
    | every page goes to the License page and the API returns 403.
    */
    'license_required' => (bool) env('PANEL_LICENSE_REQUIRED', true),

    /*
    | Ask the billing app again after this many minutes.
    */
    'license_check_minutes' => (int) env('PANEL_LICENSE_CHECK_MINUTES', 60),

    /*
    | When the billing app cannot be reached, the panel still works for
    | this many hours after the last good check. Zero locks it at once.
    */
    'license_grace_hours' => (int) env('PANEL_LICENSE_GRACE_HOURS', 72),

    /*
    | A new install works for this many days without a license key. The
    | start date is saved once, so an update keeps the same end date.
    | Zero turns the trial off.
    */
    'trial_days' => (int) env('PANEL_TRIAL_DAYS', 14),

    /*
    | Staging copies are removed after this many days by the daily job.
    | Zero keeps them until a person removes them.
    */
    'staging_keep_days' => (int) env('PANEL_STAGING_KEEP_DAYS', 14),

    /*
    |--------------------------------------------------------------------------
    | Services the panel may restart
    |--------------------------------------------------------------------------
    */

    'services' => ['apache2', 'mariadb', 'bind9'],

];

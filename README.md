# FreeNetly

A small web control panel for a Debian or Ubuntu server. It manages Apache
websites and MariaDB databases from one page.

This is a working base, not a finished commercial product. It has no billing,
no DNS management and no e-mail server.

## Install

On a new Debian, Ubuntu, Linux Mint or Pop!_OS server:

```sh
sudo ./install.sh
```

Or install straight from GitHub, without a local copy:

```sh
curl -fsSL https://raw.githubusercontent.com/TheAceMotiur/FreeNetly/main/install.sh | sudo bash
```

The script:

- installs Apache, MariaDB, PHP with PHP-FPM, certbot, phpMyAdmin, vsftpd
  and WP-CLI
- creates the panel database and the panel admin user
- installs the panel in `/var/www/freenetly-panel`
- serves the user panel on HTTPS port 2083 and the admin panel on HTTPS
  port 2087, like cPanel and WHM
- redirects HTTP ports 2082 and 2086 to them
- adds a daily backup job at 02:30

It prints the panel URL and the admin login. A copy is saved in
`/root/freenetly-panel-credentials.txt`.

Options:

```sh
sudo ./install.sh --port=2083 --admin-port=2087 --email=you@example.com
```

Give the public address of the server with `--ip=` when the server has more
than one address, for example a private address on a VPS network. The installer
puts the address in the panel URL, in the panel certificate and in new DNS
zones.

```sh
sudo ./install.sh --ip=203.0.113.10
```

The installer warns when the address it picked is private.

Environment variables `PANEL_PORT`, `PANEL_ADMIN_PORT`, `PANEL_HTTP_PORT`,
`PANEL_ADMIN_HTTP_PORT`, `PANEL_SERVER_IP`, `ADMIN_EMAIL`, `ADMIN_NAME`,
`ADMIN_PASSWORD` and `PANEL_DB_PASS` work too.

The installer writes `PANEL_GITHUB_REPO` and `PANEL_GITHUB_REF` to `.env`. For a
fork, run it with `--github=owner/repo` and `--ref=main`. The admin panel then
reads the newest release from that GitHub page and downloads the update from
it. The Panel update page has a button for the newest release and one for the
branch.

Run `sudo ./install.sh --check` first to see the server state. It changes
nothing. Then run the installer. It keeps the app key, the admin password and
the panel database password, so existing logins keep working.

Websites made by a version before PHP-FPM are still on the old vhost. Delete
and create them again in the panel to give them their own user and pool.

## Two areas

- **User panel**, port 2083: the tools for daily work. Everyone uses this page.
- **Admin panel**, port 2087: the WHM style area for server work. Only admins
  can open it. Admin pages opened on 2083 are sent to 2087.

Both areas share one login and one session. The ports are set in `.env` as
`PANEL_PORT` and `PANEL_ADMIN_PORT`. The installer enforces them with
`PANEL_ENFORCE_PORTS=true`.

## Hosting packages and accounts

A **hosting package** holds the limits: disk, bandwidth, FTP accounts, MySQL
databases, addon domains and parked domains. The installer adds a **Default**
package with 1 GB disk, 50 GB bandwidth, 3 FTP accounts, 5 MySQL databases,
5 addon domains and 6 parked domains.

An **account** is a domain plus a package plus a login for the user panel. The
admin creates accounts on port 2087. The account login is an operator, so it
cannot open the admin panel.

The panel enforces every limit in the package: addon domains (websites), MySQL
databases, FTP logins and parked domains. Disk use and bandwidth are measured
from the server. Uploads and file writes stop at the disk limit.

An admin can suspend an account. A suspended account cannot log in, and its
website shows a "This account is suspended" page. Its FTP logins are locked and
its cron jobs stop. The admin can resume it, set a new password, change its
package or remove it.

Each site has its own PHP-FPM pool. A pool has at most 8 workers, a 256 MB
memory limit and a 120 second time limit per request. The disk use and the
bandwidth of each account come from the server.

Create an account from the command line too:

```sh
cd /var/www/freenetly-panel
sudo -u www-data php artisan panel:account example.com owner@example.com \
  --password='a long password' --package=Default
```

## What the panel does

- **Dashboard**: host, operating system, memory, disk, uptime, versions and
  service state.
- **Websites**: create a domain with its own Linux user and PHP-FPM pool,
  enable, disable or delete it. Choose the PHP version per site. Files go to
  `/var/www/<domain>/public_html`.
- **HTTPS**: request a Let's Encrypt certificate for a site with one button.
  certbot renews it, and a deploy hook reloads Apache.
- **Site tools**: read the access and error log, and see the disk usage.
- **Databases**: create a MariaDB database with its own user and a generated
  password, or drop both.
- **Backups**: make a full backup (all sites and databases) or one site, then
  download, restore or delete it. A daily job runs at 02:30.
- **Cron jobs**: add a schedule and a command. It runs as the site user, or as
  `www-data` when no site is chosen.
- **Services**: restart Apache and MariaDB, and set the server timezone.
- **Accounts** (admin panel): create a domain, pick a package, and give the
  owner a login for the user panel.
- **Hosting packages** (admin panel): add or change packages and pick the
  default one.
- **Packages** (admin panel, system packages): install or remove software from a fixed
  catalog, and install system updates. The catalog is
  `/usr/local/share/freenetly/packages.conf`.
- **File manager**: browse the site folder, upload files, create folders,
  edit text files up to 1 MB, rename and delete.   Download a file, copy or move it, make a zip archive, unpack a zip file, set
  permissions and search by name. Every action goes through the root helper, so
  paths stay inside the site.
- **FTP accounts**: add an FTP login for a site with a generated password.
  The login is a system user with no shell and sees only its site folder. The
  server accepts plain FTP and explicit FTPS (FTP over TLS).
- **Parked domains**: point another domain at an existing site.
- **WordPress**: install WordPress on a site with one button. The task runs in
  the queue and the page shows the admin login when it is done.
- **Staging copy**: copy a site to a new domain, with or without a database.
  A database copy goes into a new database with its own user. Push the staging
  files back to the live site; tick "database too" to copy the staging database
  into the live one. A file backup and a database dump come first, so
  "Undo the push" puts both back.
- **PHP settings**: set the memory limit, the time limit, the upload size and
  the process count of each site. The values stay when you change the PHP
  version.
- **Bandwidth limit**: an hourly check blocks the sites of an account that used
  the whole monthly bandwidth of its package. The count adds the port 80 log and
  the HTTPS log. The site shows a short page and opens again when the new month
  starts.
- **Firewall and bans** (admin panel): see the ufw state and its rules, open or
  close a port, turn the firewall on or off, and ban or free an address with
  fail2ban. The panel keeps the SSH port and its own ports open, and it
  refuses to remove a rule for SSH or for a panel port.
- **Mail delivery** (admin panel): check the MX, SPF, DKIM and DMARC records
  and the PTR of the server, read the mail queue, send it again or empty it, and
  open the webmail link from `PANEL_WEBMAIL_URL`. "Make DKIM key" makes a
  signing key with opendkim and adds the TXT record to the zone of this server.
  The panel also adds the MX, SPF and DMARC records with one button.
- **Site rules**: add a redirect, block an IPv4 address or give a site its own
  error page. The panel writes one Apache file per site and keeps the old file
  when Apache refuses a rule.
- **Panel certificate** (admin panel): see the certificate of ports 2083 and
  2087, its name, who signed it and its last day. Ask Let's Encrypt for a
  trusted certificate with a name that points to this server, or paste a
  certificate and its key. A renewed certificate is copied in place and Apache
  reloads.
- **Disk quota** (admin panel): turn the disk quota on and put the package
  disk limit on each site. The package limit covers the whole account, so it is
  split over the sites of that account; the limits add up to the package
  limit. The limit is applied every hour and from the Accounts page.
- **Backup check**: the panel opens a backup in a temporary folder and counts
  the files, the databases and the tables. The live sites do not change. The
  newest full backup is checked each day at 03:40. The Backups page shows a
  checked badge and an off-site badge.
- **Backup preview and retention**: preview a backup to see which sites and
  databases it holds before a restore. Restore one database or one file from
  the preview page. Old backups are removed after `PANEL_BACKUP_KEEP_DAYS` days
  (14 by default). The admin can copy one backup off-site with a button, and
  the hourly alert warns when no off-site copy is set or the copy is old.
- **Login protection**: a failed panel login goes to
  `/var/log/freenetly-auth.log`, and fail2ban blocks the address after 5
  failures in 10 minutes. A session ends after 30 minutes without a click
  (`PANEL_SESSION_MINUTES`). A login that an admin made must choose a new
  password at the first sign-in.
- **Background tasks**: WordPress installs and panel updates run in a queue, so
  the page answers at once and a task cannot start twice. The page shows the
  state and refreshes itself.
- **Panel update** (admin panel): copy a newer panel from the update folder,
  make a file backup and a database snapshot, run Composer and the migrations,
  check the panel health, and go back to the old files and the old database if
  a step fails. The backups are in `/var/backups/freenetly`.
- **Account actions** (admin panel): suspend, resume, set a new password,
  change the package or remove an account.
- **Admin home** (port 2087): server information, service state, and links to
  every admin task.
- **Password reset**: a "Forgot the password?" link sends a reset link by
  e-mail. An admin can also make a reset link on the Accounts page and send it
  by hand, which works before mail is set up.
- **Security**: two factor login with an authenticator app. Every new or
  changed login needs 12 characters or more, with letters and numbers. Set
  `PANEL_ADMIN_IPS` to a comma separated list of addresses or networks that
  may open the admin panel. Empty allows every address.
- **Alerts**: an hourly check reports a low disk, a stopped service, an old
  backup, a certificate that ends soon and suspended accounts. The result
  shows on the dashboards. It goes by e-mail when `PANEL_ALERT_EMAIL` is set.
  Set `PANEL_ALERTS=false` to turn every alert off: the box, the e-mail and
  the webhook.
- **Panel log** (admin panel): the end of the panel log on one page. It turns
  over each day with the other logs.
- **HTTPS only**: a site with a certificate can send every visitor to HTTPS
  and add HSTS. The button is on the Websites page.
- **Alerts**: the panel warns when the disk quota is off, the backup check
  failed, the mail queue is long, the restore test failed or a site
  certificate ends soon.
- **Site certificate alerts**: the panel reads the real certificate of every
  site with HTTPS and warns at 21 days and at 7 days. The admin certificate
  page lists the days left and has a "Renew now" button.
- **Panel rollback**: every update keeps the files and the database of the
  version before it. The Panel update page lists the three newest releases
  and has a "Go back" button.
- **Backup plan and restore test**: the Backups page sets the frequency, the
  time and the days to keep. A restore test imports the newest full backup
  into a temporary database and removes it again. It runs about once a month
  and from the button (`panel:restore-drill`).
- **Whole-server backup**: a full backup now holds the mail folders, the DNS
  zones, the Apache sites, the per-site settings, the cron files and the panel
  database. "Restore whole server" puts them all back, and keeps a copy of the
  current state first.
- **Slow tasks** (admin panel): the task list and the failed queue jobs on one
  page, with "Run again", "Retry" and "Remove". The alert check warns about a
  failed task.
- **DNS record edit**: every record on the DNS page has an Edit button. A bad
  value is refused before the zone is written, and a zone that BIND rejects is
  put back as it was.
- **Two more alerts**: the check runs `apache2ctl configtest`, so a vhost with a
  syntax error shows up before the next reload fails. It also warns when the
  newest full backup does not hold the mail, the DNS zones and the panel
  database.
- **Real sizes**: the E-mail page shows the bytes on disk for each mailbox and a
  total, with an "almost full" badge at 90% of the quota. The Databases page
  shows the size of each database and a total (`mail:size`, `db:size`).
- **Password reset without a delete**: a mailbox gets a new password from the
  E-mail page, and the mail stays. An FTP login gets a new random password from
  the FTP page (`ftp:passwd`), shown once. A database user gets a new password
  from the Databases page, shown once.
- **Mailbox quota**: the size limit of a mailbox can be changed on the E-mail
  page. Dovecot reads the new limit at the next login, and the mail stays.
- **Main website guard**: the website that holds the domain of an account
  cannot be deleted on the Websites page. Remove the account instead, so the
  account never shows a domain without a website.
- **Helper tests**: `bash tests/helper/helper_test.sh` checks the argument
  checks of the root helper. It needs no root and changes nothing.
- **Command line**: `panel:ftp list|delete`, `panel:parked list|delete`,
  `panel:db-snapshot` and `panel:db-restore` work without the web pages.
- **Users**: admins and operators. Operators manage sites, databases, backups
  and cron jobs. Admins also manage users, read the activity log and restore a
  backup.
- **Activity log**: who changed what, with time and IP address.
- **phpMyAdmin**: on the panel port at `/phpmyadmin`. An admin can open it
  with single sign-on from the admin home page; other users log in with their
  own database user.

## How it stays safe

The panel runs as `www-data`. It cannot run root commands directly. Every
change that needs root goes through one fixed script:

- `/usr/local/sbin/freenetly-helper` (root owner, mode 0750)
- allowed only for `www-data`, through `/etc/sudoers.d/freenetly-panel`
- arguments are passed as a list, never through a shell
- the helper checks every domain, PHP version, database name, backup name and
  service name again

Each website runs under its own Linux user and PHP-FPM pool, with a limited
`open_basedir` and shell functions disabled. Site files are not readable by the
users of other sites.

Database work uses the panel's MariaDB user with `GRANT OPTION`. Identifiers
are checked before they go into SQL.

## Day to day

```sh
sudo systemctl status apache2 mariadb php8.3-fpm
sudo tail -f /var/log/apache2/error.log
sudo tail -f /var/log/apache2/freenetly-panel-error.log
sudo tail -f /var/log/freenetly-backup.log
```

Clear the config cache after you change `.env`:

```sh
sudo -u www-data php /var/www/freenetly-panel/artisan optimize:clear
```

Add or change an admin user:

```sh
sudo -u www-data php /var/www/freenetly-panel/artisan panel:admin --email=you@example.com
```

Make a backup from the command line:

```sh
sudo -u www-data php /var/www/freenetly-panel/artisan panel:backup
```

### Panel certificate

The installer makes a self-signed certificate in `/etc/ssl/freenetly`. Browsers
show a warning for it. For a trusted certificate, point a domain to the server
and run:

```sh
sudo certbot certonly --standalone -d panel.example.com
```

Then set `SSLCertificateFile` and `SSLCertificateKeyFile` in both HTTPS blocks
of `/etc/apache2/sites-available/freenetly-panel.conf` and reload Apache.

### Packages

The Packages page is for admins only. It reads the catalog in
`/usr/local/share/freenetly/packages.conf`, one line per package:

```
git|Version control
```

The helper refuses any package that is not in that file. Add a package to the
file and the Install button appears on the page. Editing the file needs root.

Apache, MariaDB, PHP, FPM, `libapache2-mod-fcgid` and certbot are protected.
The helper refuses to remove them.

### PHP versions

Only PHP 8.3 FPM is installed by default. Install another version with
`apt-get install php8.2-fpm`, then choose it per site in the panel.

### Uninstall

```sh
sudo ./uninstall.sh
```

This removes the panel and keeps website files, databases, phpMyAdmin and
backups. `--purge` also removes the panel files and the panel database.

## Off-site backup copy

After each full backup the panel can copy the file to another place. Install
`rclone`, run `rclone config` once, then set the command in `.env`:

```sh
PANEL_OFFSITE_CMD="rclone copy {file} remote:freenetly/backups"
```

`{file}` becomes the path of the new backup. The command runs as `www-data`.
A failure shows as a warning in the backup job log and in the activity log.

## Queue worker

WordPress installs and panel updates run in a queue. The installer adds the
service `freenetly-queue` and starts it. Check it with:

```sh
sudo systemctl status freenetly-queue
```

## More documents

- `docs/disk-quota-plan.md`: how to enforce the disk limit on the file system.
- `docs/dns-and-email.md`: what DNS zones and e-mail mailboxes need.

## Before production use

- Replace the self-signed panel certificate with a trusted one.
- Review the sudoers rule and the helper script yourself.
- Keep `APP_DEBUG=false` (the installer sets it).
- Test a restore before you trust the backups.

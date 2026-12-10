# FreeNetly

A small web hosting control panel built with Laravel 13, Inertia v3 and Vue 3.

It manages websites, databases, mailboxes and FTP accounts. It installs one web
server stack and keeps every site on it: **Nginx in front, Apache behind it**.

## The stack

| Part | Role |
|---|---|
| Nginx | Owns ports 80 and 443. Ends TLS, compresses and proxies every request. |
| Apache | Listens on `127.0.0.1:8080` only. Runs PHP and honours `.htaccess`. |
| PHP-FPM | Serves PHP through a Unix socket, reached by Apache `mod_proxy_fcgi`. |

Why this pair: WordPress and other legacy sites often need `.htaccess` and
`mod_rewrite`. Apache gives that, and Nginx gives fast TLS and static files in
front of it. There is no second stack to choose, so the panel has no stack
picker.

## Requirements

- PHP 8.3 or newer. The panel provisions the PHP runtime it runs on (8.4 here).
- Composer.
- Node.js and npm, to build the panel.
- SQLite by default; any Laravel database works.
- A Linux host with root rights for the real install (packages, `/etc` files,
  service reload).

On Windows, or without root, the panel still installs its records and writes
every generated file, but it records the host commands as **pending** for an
administrator. It never pretends a command ran.

## Quick start

```bash
chmod +x install.sh
./install.sh --prod
```

Then open <http://127.0.0.1:8000/installer> and press **One-click install**.

The setup is fresh. It adds no websites, databases, mailboxes or sample
accounts. The panel starts empty.

- `--prod` installs PHP dependencies without dev packages.
- `PANEL_ADMIN_PASSWORD` sets the password of the first administrator. Without
  it, the script makes a random password and prints it.
- `PORT` (default 8000) and `HOST` (default 127.0.0.1) change the address.

The script checks for PHP, Composer and npm, installs dependencies, creates
`.env`, makes the schema, creates the first administrator, records the stack,
builds the frontend and starts the panel.

### First sign in

The login works like WHM: the login name is the server user, usually `root`.

- The panel makes one administrator. Its login name is the user that ran the
  script, usually `root`.
- Its password is `PANEL_ADMIN_PASSWORD`, or the random one the script prints.
  Set `PANEL_ADMIN_PASSWORD` to the root password to sign in with `root` and
  the root password, as in WHM.
- The panel keeps its own password. It does not read the system password.
- Open `/login` and sign in with that name and password.
- Change the password on the account page after the first sign in.

### Manual start

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan panel:install
npm install && npm run build
php artisan serve
```

`panel:install` creates the first administrator when none exists. It uses the
server user name and prints the password once.

## What the installer does

Each press creates an install record and runs these steps in order. The page
shows the stage, a progress bar and the output of each step.

| Step | Action |
|---|---|
| Server checks | OS, root rights, package manager, writable storage, disk space, busy ports |
| OS packages | Installs the missing packages with `apt-get`, `dnf` or `apk` |
| PHP runtime | Records the runtime PHP version |
| TLS certificates | Creates a self-signed certificate for each SSL site |
| Virtual host files | Writes the Nginx front and Apache backend for every site |
| Host files | Copies them to `/etc`, enables the sites, keeps a backup |
| Configuration test | Runs `nginx -t` and `apachectl configtest` |
| Service reload | Reloads Nginx and Apache, only if the test passed |
| Start at boot | `systemctl enable --now` for each service, or `/etc/init.d` |
| End-to-end check | Calls each active site through Nginx and reports the status code |
| Stack recorded | Moves every site to the hybrid setup and saves the detected versions |

When the panel runs as root on Linux it starts the work in its own process
(`php artisan panel:install --install-id=N`) and the page polls the progress.
A second press while a run is younger than five minutes returns the running
install instead of starting another.

If the config test fails, the installer puts the previous host files back and
reloads, so a bad file never becomes live.

## Who can do what

The panel has two roles.

| | Administrator | Account |
|---|---|---|
| Sees | every website, database, mailbox and FTP user | only its own |
| Creates accounts | yes | no |
| Sets limits | yes | no |
| Suspends an account | yes | no |
| Reads the audit trail | yes | no |
| Changes its own password | yes | yes |
| Blocked by its own limits | no | yes |

An account cannot open, edit or delete a row that belongs to another account.
The panel answers 403 instead, and every list query is scoped before it reaches
the page.

**Limits.** Each account has a maximum for websites, databases, mailboxes, FTP
users and database disk. Leave a field empty to use the server default from
`config/panel.php`. Zero blocks new items. The create buttons return a field
error when the account is full.

**Safety rules.** The last administrator cannot lose admin rights, be suspended
or be deleted. Nobody can delete or suspend their own account. An account that
still owns items cannot be deleted, so its data is never orphaned.

## Panel pages

- **Sign in** – the only page a guest can reach, next to the installer.
- **Dashboard** – usage meters, recent websites, server facts, and for an
  administrator the account totals.
- **Websites** – list, create, edit, delete, preview the generated config. An
  administrator also sees the owning account and can move a site to it.
- **Databases** – database instances and charsets.
- **Mail** – mailboxes, quotas, forwarders.
- **FTP** – FTP accounts and protocols.
- **Services** – binaries found on the host, by category.
- **Your account** – name, e-mail, password and your own limits.
- **Accounts** – administrator only: create accounts, set limits, suspend,
  reactivate, reset a password, delete.
- **Activity** – administrator only: the last 100 changes, with the account
  that made them.
- **Installer** – the stack, its health, the last receipt, regenerate, rollback
  and forget. It stays open before the first account exists, behind its token.

## Commands

```bash
php artisan panel:install                 # install or reinstall the stack
php artisan panel:install --install-id=3  # continue a record from the panel
php artisan panel:admin                   # create or promote an administrator
php artisan panel:admin --username=root --password=...
php artisan panel:installer-token         # show the remote access token
php artisan migrate                       # schema
php artisan test --compact                # tests
vendor/bin/pint                           # code style
npm run build                             # frontend bundle
```

`panel:admin` uses the server user as the login name when `--username` is
empty. It prints the login name and the password.

## Installer access

The installer rewrites every website, so it is locked:

- Requests from `127.0.0.1` and `::1` are allowed.
- Any other client needs `?token=…` or an `X-Panel-Token` header.
- The token is created on first use and kept in `storage/app/panel-install.token`.
- `php artisan panel:installer-token` prints it.

## Files the panel writes

| Path | Contents |
|---|---|
| `storage/app/private/generated/hybrid/<domain>-nginx.conf` | Nginx front block |
| `storage/app/private/generated/hybrid/<domain>-apache.conf` | Apache backend vhost |
| `/etc/nginx/sites-available/<domain>.conf` | Enabled through `sites-enabled` |
| `/etc/apache2/sites-available/<domain>.conf` | Enabled through `sites-enabled` |
| `/etc/apache2/conf-available/freenetly-ports.conf` | `Listen 127.0.0.1:8080` |
| `/etc/letsencrypt/live/<domain>/fullchain.pem` | Self-signed certificate |
| `/etc/letsencrypt/live/<domain>/privkey.pem` | Its key |
| `storage/app/installer-backups/<install id>/` | Backup used by rollback |
| `storage/logs/install-<install id>.log` | Output of the background run |

## Configuration

`config/panel.php` holds the whole stack definition:

- `installer.token_file`, `installer.minimum_free_mb`, `installer.apply_to_host`
- `stack.ports` (80 and 443)
- `stack.components` – label, version, package, binaries, paths, service,
  size in MB and port for each of the eight components
- `services` – the binaries the panel looks for on the host

The Apache backend port comes from `stack.components.apache.port` (8080). Change
it there and every generated file follows.

## Project layout

```
app/
  Console/Commands/     panel:install, panel:admin, panel:installer-token
  Enums/                HostingStack, WebServerEngine, DatabaseEngine, FtpProtocol,
                        ResourceStatus, UserRole
  Http/Controllers/     Auth, Account, Admin\User, Admin\Activity, Dashboard,
                        Website, Database, Mail, FTP, Service, Installer
  Models/               User, Website, DatabaseInstance, MailAccount, FtpAccount,
                        ServerStack, StackInstall, ActivityLog
  Models/Concerns/      OwnedByUser (visibleTo scope and per-row check)
  Services/             StackInstaller, StackManager, HostExecutor, HostConfigWriter,
                        CertificateProvisioner, CommandRunner, ConfigPublisher,
                        WebServerConfigGenerator, StackHealth, PreflightInspector,
                        ServiceProbe, AccountLimits
resources/js/pages/     auth/Login, Dashboard, account, admin, websites, databases,
                        mail, ftp, services, installer
config/panel.php        the stack, its packages and the default limits
```

## Limits

- Every panel page needs a signed-in account, except the installer. The
  installer keeps its own localhost-or-token gate, so it works before the first
  account exists.
- The panel does not send e-mail. There is no password reset mail; an
  administrator resets a password or you run `php artisan panel:admin`.
- Certificates are self-signed. Replace the two files with a signed pair when
  you have one; the virtual host does not change.
- **Forget this stack** removes only the panel record. Packages, `/etc` files,
  certificates and data stay on disk, and the sites keep serving.
- Host steps that need root stay pending when the panel is not root, and are
  shown with their exact commands.

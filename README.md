# FreeNetly

A small web control panel for a Debian or Ubuntu server. It manages Apache
websites and MariaDB databases from one page.

The panel has no billing pages, no invoices and no payment record. A new
install gets a 14-day trial. After the trial the panel needs a license key.
See [License and trial](#license-and-trial).

## Install

On a new Debian, Ubuntu, Linux Mint or Pop!_OS server:

```sh
sudo ./install.sh
```

Or install straight from the FreeNetly server, without a local copy:

```sh
curl -fsSL https://freenetly.com/install.sh | sudo bash -s -- --token=YOUR_PANEL_TOKEN
```

The panel source is private. The installer needs a read-only panel token to
download the panel. Ask FreeNetly for a token, and pass it with `--token=`.
The installer saves it as `PANEL_TOKEN` in `.env`, so the Panel update page
uses it too. With a local copy, run `sudo ./install.sh --token=YOUR_PANEL_TOKEN`;
the code is copied from the local folder and the token is saved for updates.

The script:

- installs Apache, MariaDB, PHP with PHP-FPM, certbot, phpMyAdmin, Roundcube,
  vsftpd and WP-CLI
- creates the panel database in MariaDB
- installs the panel in `/var/www/freenetly-panel`
- serves the user panel on HTTPS port 2083 and the admin panel on HTTPS
  port 2087, like cPanel and WHM
- redirects HTTP ports 2082 and 2086 to them
- adds a daily backup job at 02:30

It prints the panel URLs. The admin login is your server username and server
password. The installer does not create or print a separate panel password.
The panel does not use SQLite; its data and login records use MariaDB.
The URLs and the panel database login are saved in
`/root/freenetly-panel-credentials.txt`.

Options:

```sh
sudo ./install.sh --port=2083 --admin-port=2087 --email=you@example.com
```

`--email` sets the contact address for alerts and Let's Encrypt. It is not a
panel login. When the address is not valid for Let's Encrypt, the panel uses
`admin@` and the site domain for the certificate request.

Give the public address of the server with `--ip=` when the server has more
than one address, for example a private address on a VPS network. The installer
puts the address in the panel URL, in the panel certificate and in new DNS
zones.

```sh
sudo ./install.sh --ip=203.0.113.10
```

The installer warns when the address it picked is private.

At the end of the install, the panel tries to get a trusted certificate from
Let's Encrypt for the user panel (port 2083) and the WHM panel (port 2087). One
certificate covers both ports. Give the host name with `--panel-host=` when you
already have it:

```sh
sudo ./install.sh --ip=203.0.113.10 --panel-host=panel.example.com
```

Without `--panel-host=`, the installer uses the server host name when its A
record points to this server. When the DNS record is missing or Let's Encrypt
refuses the request, the panel keeps its self-signed certificate and stays
online. You can try again from the Panel certificate page in WHM.

Environment variables `PANEL_PORT`, `PANEL_ADMIN_PORT`, `PANEL_HTTP_PORT`,
`PANEL_ADMIN_HTTP_PORT`, `PANEL_SERVER_IP`, `PANEL_CONTACT_EMAIL`,
`PANEL_SSL_HOST` and `PANEL_DB_PASS` work too. `ADMIN_EMAIL` is still read as
the contact address.

The installer writes `PANEL_REPO`, `PANEL_REF` and `PANEL_TOKEN` to `.env`.
For a fork, run it with `--repo=owner/repo` and `--ref=main`. The admin panel
then reads the newest release from that source and downloads the update from
it. The download uses the token when it is set, so set `PANEL_TOKEN` (or run
the installer again with `--token=`). The Panel update page has a button for
the newest release and one for the branch.

Run `sudo ./install.sh --check` first to see the server state. It changes
nothing. Then run the installer. It keeps the app key and the panel database
password, so existing sessions and data keep working.

Log in to the panel with the server user that ran the installer, or with
`root`, and the server password. The helper checks the password against the
server account. Root and users in the `sudo`, `admin` or `wheel` group can
open the admin panel. The panel stores an admin record at the first server
login. It never creates a random admin password.

Websites made by a version before PHP-FPM are still on the old vhost. Delete
and create them again in the panel to give them their own user and pool.

## Two areas

- **User panel**, port 2083: the tools for daily work. Everyone uses this page.
- **Admin panel**, port 2087: the WHM style area for server work. Only admins
  can open it. Admin pages opened on 2083 are sent to 2087. Its links,
  including the PHP selector and phpMyAdmin, stay on port 2087.

Each area has its own login and its own session. A login or a logout in one
area does not change the other area. A hosting account signs in on port 2083.
An admin signs in on port 2087. When an admin opens an account from the admin
panel, the user panel opens that account on port 2083. The ports are set in
`.env` as `PANEL_PORT` and `PANEL_ADMIN_PORT`. The installer enforces them with
`PANEL_ENFORCE_PORTS=true`.

## Hosting packages and accounts

A **hosting package** holds the limits: disk, bandwidth, FTP accounts, MySQL
databases, addon domains, parked domains, mailboxes, mail aliases and site
backups. The installer adds a **Default** package with 1 GB disk, 50 GB
bandwidth, 3 FTP accounts, 5 MySQL databases, 5 addon domains, 6 parked
domains, 10 mailboxes, 10 mail aliases and 10 site backups.

An **account** is a domain plus a package plus a login for the user panel. The
admin creates accounts on port 2087. The account login is an operator, so it
cannot open the admin panel.

The panel enforces every limit in the package: addon domains (websites), MySQL
databases, FTP logins and parked domains. Disk use and bandwidth are measured
from the server. Uploads and file writes stop at the disk limit.

An admin can suspend an account. A suspended account cannot log in, and its
website shows a "This website is suspended" page. Its FTP logins are locked and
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
  `/var/www/<domain>/public_html`. A new site starts with a welcome page that
  says the website is ready. The owner can replace it with their own site.
- **HTTPS**: request a Let's Encrypt certificate for a site with one button.
  When you add a website, a subdomain or an account, the form has a **Try
  HTTPS now** box that is on by default. The panel then asks Let's Encrypt at
  once. If the request fails, the site stays online on HTTP and the page says
  why. certbot renews every certificate, and a deploy hook reloads Apache.
- **SSL / HTTPS page**: the user panel and WHM each have an **SSL / HTTPS**
  page. It lists every website and subdomain with its HTTPS state, certificate
  file, end date and days left. A site or subdomain gets an Enable HTTPS button
  there, and a site with HTTPS gets the HTTPS only switch. In WHM the page also
  shows the panel certificate of ports 2083 and 2087 and has a renew button.
  The Accounts page has an Enable HTTPS button on each account row.
- **Site tools**: read the access and error log, and see the disk usage.
- **Databases**: create a MariaDB database with its own user and a generated
  password, or drop both.
- **Database group**: the user panel and WHM sidebar have a Database group
  with phpMyAdmin, Databases, Database Wizard and Remote Database. The wizard
  makes a database and its user in one step, then shows the details for the
  site config file. Each database has a Backup button. A database backup holds
  one database; restore writes it over the current tables. Account owners can
  download, restore and delete their own database backups. Database actions
  (create, password change, drop, remote access, backup, restore) go in the
  activity log.
- **Remote Database**: lets a database user connect from a remote IP address
  or host name with its own password. The page shows the server address, the
  port and the allowed hosts. A mixed wildcard and the `_` wildcard are
  refused. The `%` wildcard needs a confirmation box before it works.
- **Backups**: make a full backup (all sites and databases) or one site, then
  download, restore or delete it. A site backup holds the files of one website
  only. It does not hold databases; use a database backup for a database. An
  account restores its own site backups in the user panel. A daily job runs at
  02:30.
- **Cron jobs**: add a schedule and a command. It runs as the site user, or as
  `www-data` when no site is chosen.
- **Services**: restart Apache and MariaDB, and set the server timezone.
- **Terminal** (admin panel): a command line with a root prompt. Type a
  command and press Enter. `cd /path` changes the folder, `clear` empties the
  screen, Arrow Up shows the last command and Tab completes a folder name.
  The page keeps the last 50 commands. "Copy output" copies the screen and
  "Download" saves it as a text file. A command stops after 60 seconds. Only
  a server admin can open the page. Each command is written to the activity
  log.
- **Accounts** (admin panel): create a domain, pick a package, and give the
  owner a login for the user panel.
- **Hosting packages** (admin panel): add, change or delete packages and pick
  the default one. A package that an account still uses cannot be deleted. A
  new limit below what an account already holds is refused.
- **Mail limits**: each package sets the number of mailboxes and the number of
  aliases. The E-mail page shows the count and stops at the limit. A mailbox
  can be turned off and on again without deleting its mail. An alias or a
  catch-all also adds the MX, SPF and DMARC records to the DNS zone.
- **Spam and virus protection**: each mail domain has an on/off switch, a spam
  score from 1 to 10, a virus check switch and allow or block rules for an
  address or a whole domain. The helper writes the policy per domain and one
  SpamAssassin file for Amavis. The installer adds SpamAssassin, ClamAV and
  Amavis when they are available.
- **Autoresponder**: each mailbox has a vacation message with a subject, a text
  and an optional end date. The helper writes the reply text for Dovecot.
- **Webmail (Roundcube)**: the installer installs Roundcube with SQLite and
  the PHP SQLite extension, then connects it to the local Dovecot IMAP and
  Postfix SMTP services. It serves
  Roundcube at `/webmail` and saves the address for the panel. The Mail delivery
  page can install Roundcube again or set another web address by hand. When the
  apt package cannot be installed, the page shows the reason that apt gives.
  Apache sends `/webmail` through the panel PHP-FPM pool. If `/webmail` shows PHP
  source code, run Panel update, then press **Repair webmail** on WHM → Mail
  delivery. It rewrites the settings, the plugin and the Apache PHP handler and
  reloads Apache. It shows the reason if the repair fails. The E-mail page,
  dashboard and WHM home show the Roundcube link.
- **Webmail sign-on**: each mailbox on the E-mail page has a Webmail button.
  The button sends the browser to Roundcube with a short one-time code, so the
  mailbox is signed in without the password. The helper writes the mailbox and
  the password to a file in `/etc/freenetly/webmail-tokens`, and the
  `freenetly_autologin` plugin reads the file once and deletes it. The code
  works for two minutes. To sign in by hand, type the full e-mail address and
  the mailbox password. A mailbox made before this update needs a new
  password once before the button can sign it in.
- **E-mail tool pages**: the E-mail section has the pages of cPanel: Email
  Accounts, Forwarders, Email Routing, Autoresponders, Default Address, Mailing
  Lists, Track Delivery, Global Email Filters, Email Filters, Email
  Deliverability, Address Importer, Spam Filters, Encryption, BoxTrapper,
  Calendars and Contacts Configuration, Calendars and Contacts Sharing,
  Calendars and Contacts Management, and Email Disk Usage. Each page has its own
  address in the user panel and in WHM, and the dashboard and WHM home link to
  all of them.
- **Mail routing and lists**: a domain can be a local or a remote mail exchanger.
  A mailing list sends one address to every member. The helper writes the
  Postfix lookups for both, and the panel update refreshes them.
- **Mail filters**: a global filter runs for every mailbox of an account, and a
  mailbox filter runs for one mailbox. The panel writes a Dovecot Sieve script
  for each mailbox. The helper turns on Sieve delivery when the `dovecot-sieve`
  package is present, and keeps the old delivery when it is not.
- **BoxTrapper**: mail from a sender that is not on the allowed list goes to the
  `BoxTrapper` folder of the mailbox. The owner adds good senders on the page.
- **Calendars and contacts**: an admin installs the Radicale service once. Each
  mailbox gets a calendar password, and a mailbox can share its calendar or its
  contacts with another mailbox. The panel writes the Radicale rights file.
- **Malware scan and web attack filter**: each site has a scan button that
  checks the files with ClamAV and common PHP web-shell patterns. The result
  and the files to check show on the Websites page. The web attack filter adds
  Apache rules that block common SQL injection, cross-site scripting and path
  attacks. The filter is off by default.
- **DNS CAA, SRV and import**: DNS zones accept CAA and SRV records. An admin
  can download a zone file and import records from text or a zone file. Bad
  lines are skipped and reported.
- **Usage history**: a daily command stores the disk and bandwidth use of each
  account. The Account page shows the last 30 days. The alerts warn at 90% of
  the package limit.
- **Bulk account actions**: the Accounts page and the Reseller page suspend,
  resume or remove several selected accounts at once.
- **Off-site backup target**: save an S3 or Backblaze B2 bucket on the Backups
  page. The secret key is encrypted in the database and kept out of the
  process list. The button and the scheduled copy use rclone. The old
  `PANEL_OFFSITE_CMD` command still works when no target is saved.
- **Mail test**: the Mail delivery page tests the DNS records of a domain and
  the local ports 25, 587, 993 and 995, and shows the first line of the answer.
- **API**: a token lists, adds and removes DNS records and databases, lists and
  suspends or resumes accounts (admin token), and lists backups and copies a
  backup off-site (admin token).
- **Real-server smoke test**: run
  `sudo /usr/local/share/freenetly/server-smoke-test.sh` after `install.sh` or
  after a server change. It checks services, ports, configuration, folders,
  the panel and the helper without changing anything.
- **Edit users and cron jobs**: an admin changes the name, the e-mail, the role
  or the password of a panel user, and clears two factor when a phone is lost.
  A cron job keeps its place when the schedule or the command changes.
- **Account search**: the Accounts page has a text search and 50 rows on each
  page.
- **Activity filters**: the activity log filters by reseller, user, action text
  and date. Old rows leave after 90 days (`panel:activity-prune`).
- **Reseller accounts** (admin panel): give a hosting account the right to make
  its own accounts. Set the number of accounts and the disk and bandwidth
  budgets. The reseller makes accounts on the Reseller page of the user panel,
  and the panel stops it at every limit. The budgets cover the packages of
  the accounts it makes, not its own website.
- **Reseller tools** (user panel): a reseller suspends, resumes, removes or
  sets a new password on its own accounts, makes a reset link and changes the
  package. It cannot touch the accounts of another reseller. The Reseller page
  shows the slots and budgets left, the packages open to resellers, the use of
  each account and a short list of the reseller limits.
- **Reseller safety** (admin panel): the admin cannot remove a reseller that
  still owns accounts, unless the admin removes the accounts with it. A new
  limit below what the reseller already uses is refused. The owner of each
  account shows on the Accounts page, and a filter shows the accounts of one
  reseller. The server home shows the reseller total.
- **Reseller suspend**: a suspended reseller takes its accounts with it, and
  they all come back on resume.
- **Reseller e-mail**: a new account owner gets the domain, login, password
  and panel address by e-mail. The reseller gets an e-mail when the admin
  changes its limits.
- **Packages for resellers**: a package is open to resellers unless the admin
  clears the box. A reseller cannot choose or move to a closed package.
- **Reseller activity**: the activity log has a reseller column and a filter,
  so each reseller's changes are on one page.
- **Packages** (admin panel, system packages): install or remove software from a fixed
  catalog, and install system updates. The catalog is
  `/usr/local/share/freenetly/packages.conf`.
- **Mobile app style**: on a phone, the user panel and the WHM area use an app-style top bar and a slide-out sidebar. The sidebar holds menu groups with submenus. Tap a group to open or close its submenu, and tap outside the sidebar to close it. The group for the open page starts open.
- **File manager**: a dark editor workspace like VS Code. The activity bar
  opens Explorer or Search, upload, new file and new folder. The Explorer is
  a lazy folder tree with show or hide hidden files, multi-select checkboxes,
  right-click actions and a menu button on each row. Files open in tabs with
  colored syntax highlighting, line numbers, a line and column status bar,
  Tab and Shift+Tab indentation, Ctrl+S save and a warning for unsaved
  changes. Drag files onto the page to upload up to 20 files at once, or use
  the upload window with an optional replace switch. Create files and
  folders, rename, delete, download, copy or move, set permissions, zip one
  item or several ticked items into one archive, unpack a zip, and preview
  images (JPG, PNG, GIF, WEBP, BMP, ICO up to 5 MB) in a tab. Search finds
  names or text inside files and opens a match at its line. Every action
  goes through the root helper, so paths stay inside the site, and the
  workspace works on a phone with a slide-out file tree.
- **FTP**: the dashboard and sidebar have an FTP group with Manage FTP, Add FTP Account and FTP Connections. Manage FTP lists the FTP logins of the account, with a new password or delete action for each login. Add FTP Account makes a login for a site with a generated password, shown once on the Manage FTP page. The login is a system user with no shell and sees only its site folder. The server accepts plain FTP and explicit FTPS (FTP over TLS). FTP Connections lists the FTP logins that are open now, with the IP address and the time online, and can close a connection. An account sees only its own logins.
- **Domain tools**: the dashboard and sidebar have a Domains group with Manage Domains, Add Domain, Add Addon Domain, Subdomains, Aliases, Redirects, DNS Zone Settings, Network Tools and Manage DNSSEC. Manage Domains lists every website, alias and subdomain of the account. Aliases are parked domains. The Redirects page adds or removes redirects for any site of the account.
- **Subdomains**: a subdomain such as `blog.example.com` gets its own Apache site and a folder inside the parent site at `/var/www/<parent>/public_html/blog`. The panel adds an A record to the parent DNS zone. Removing a subdomain removes its Apache site and that A record; its files stay on disk. Deleting a website removes its subdomain sites too.
- **Network tools**: run a DNS lookup, ping or traceroute for a domain name or IP address. The helper checks the target and stops each command after a few seconds.
- **DNSSEC**: turn DNSSEC on for a zone from Manage DNSSEC. BIND signs the zone with its default policy, and the page shows the DS record to add at the registrar. Refresh DS record reads it again after BIND makes the keys. Turn DNSSEC off on the page and remove the DS record at the registrar.
- **Parked domains**: point another domain at an existing site.
- **WordPress**: install WordPress on a site with one button. Pick the
  language, the admin user, the admin password (or leave it empty for a strong
  one), the database table prefix, and ask search engines not to list the site
  yet. The task runs in the queue and the page shows the admin login when it
  is done. The WordPress page lists each installed site with an "Uninstall
  WordPress" button. Uninstall removes the WordPress files, puts the default
  welcome page back and drops the WordPress database.
- **Staging copy**: copy a site to a new domain, with or without a database.
  A database copy goes into a new database with its own user. Push the staging
  files back to the live site; tick "database too" to copy the staging database
  into the live one. A file backup and a database dump come first, so
  "Undo the push" puts both back.
- **PHP selector**: choose the PHP version (5.6 to 8.6), the memory limit, the
  time limit, the upload size, the process count and the PHP extensions of each
  site on one page. Tick an extension to turn it on, or clear it to turn it
  off. The newest ionCube Loader is in the list for every PHP version that has
  a loader. The values stay when you change the PHP version. A site with
  custom extensions gets a private PHP-FPM service with only the selected
  modules. Other sites stay on the shared pool and the server default
  extensions. The simple PHP settings page also stays.
- **PHP settings**: set the memory limit, the time limit, the upload size and
  the process count of each site. The values stay when you change the PHP
  version.
- **Site error pages**: Apache shows a friendly FreeNetly page for 400, 401,
  403, 404, 410, 429, 500, 502, 503 and 504 errors of each site. A site rule can
  replace a code with its own page. The suspended and welcome pages use the
  same clean layout.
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
  open the webmail link from `PANEL_WEBMAIL_URL`. The page also checks domains
  that have only an alias or a catch-all. "Make DKIM key" makes a signing key
  with opendkim and adds the TXT record to the zone of this server. The panel
  also adds the MX, SPF and DMARC records with one button. If BIND refuses the
  zone, the new records are removed again.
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
  (`PANEL_SESSION_MINUTES`). A hosting login that an admin made must choose a
  new password at the first sign-in.
- **Background tasks**: WordPress installs and panel updates run in a queue, so
  the page answers at once and a task cannot start twice. The page shows the
  state and refreshes itself.
- **Panel update** (admin panel): copy a newer panel from the update folder,
  make a file backup and a database snapshot, run Composer and the migrations,
  check the panel health, and go back to the old files and the old database if
  a step fails. The backups are in `/var/backups/freenetly`.
- **Account actions** (admin panel): suspend, resume, set a new password,
  change the package or remove an account. Each password and package change
  goes into the activity log.
- **Remove a site or account**: the form asks whether to delete the site files.
  If you do not tick it, the panel archives the files in
  `/var/backups/freenetly/removed-sites`, which only root can read. The panel
  also removes the site backups of each removed website. A new site with the
  same domain cannot use old files.
- **Sign-in history**: the Users page and the Account page show the last
  sign-in and the address it came from.
- **Mail password rule**: a mailbox password needs 12 characters or more, with
  letters and numbers, like a panel login.
- **Own details**: a hosting user changes the own name and e-mail on the
  Account page. The current password is needed. A server login uses the
  server password and changes it on the server with `passwd`.
- **Catch-all address**: one form on the E-mail page sends every unknown
  address of a domain to one inbox. Postfix reads the alias `@domain`.
- **Change a site domain**: a site moves to a new name from the Websites page.
  The panel makes a backup, copies the files, removes the old site, archives the
  old files and starts the new site without HTTPS. Mail and parked domains must
  go first.
- **API writes**: a token makes a website, makes a mailbox and removes a
  mailbox, inside the limits of its owner.
- **Site backup choice**: a user picks the website to back up on the Backups
  page, and the E-mail, Users and Backups lists have pages.
- **One place for a domain**: a domain can be a website, the main domain of
  an account, or a parked name, never two of them. The panel refuses the
  second use.
- **Package fit**: the panel refuses a package change when the account already
  holds more websites, databases, FTP logins or parked names than the new
  package allows.
- **Two factor tries**: five wrong codes end the login, and the user signs in
  again.
- **DNS zone guard**: the panel refuses to remove a zone that still belongs to
  a live website, parked domain or account. An account can create a missing
  zone for its own parked domain. Nameserver records and the ns1 and ns2
  address records stay with the admin.
- **Admin home** (port 2087): account, reseller, DNS and mailbox counts,
  server information, service state, and links to every admin task in groups.
  The user panel and WHM menus use the same groups: websites, e-mail and DNS,
  databases, backups, server, account and reseller.
- **Login and password reset**: a hosting account logs in with its username
  or email. The admin sets the username when the account is made. A "Forgot a
  hosting account password?" link sends a reset link by e-mail. An admin can
  also make a reset link on the Accounts page, or set a new password and send
  it by e-mail with "Reset and email password". The installer sets PHP mail
  with the local sendmail. Server logins use the server password and cannot be
  reset by e-mail.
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
  and add HSTS. The button is on the Websites page. Set
  `PANEL_FORCE_HTTPS=true` when a proxy ends HTTPS and the panel still builds
  http links.
- **Reverse proxy**: set `PANEL_TRUSTED_PROXIES` to the proxy addresses, or
  to `*` when the proxy changes its address. The panel then shows the real
  visitor address and builds HTTPS links. Empty trusts no proxy. The list is
  read at request time, so `php artisan optimize` does not break it.
- **Public address**: set `PANEL_PUBLIC_URL` (for example
  `https://panel.example.com`) when a tunnel or a proxy rewrites the Host
  header. Every panel link and redirect then uses this address. Empty uses
  the address of the request.
- **Error pages**: a 403, 404, 419, 429, 500 or 503 answer shows a small
  FreeNetly page with a plain message and a link back to the panel. A
  database error shows a short message; the details go to the panel log.
- **Browser guards**: every panel page sends `X-Frame-Options`, a
  no-sniff type, a same-origin referrer and a small permissions policy. An
  HTTPS page also sends HSTS for one year.
- **Activity log size**: rows older than `PANEL_ACTIVITY_KEEP_DAYS` days (90 by
  default) leave each night at 04:10. Zero is not allowed. The command
  `panel:activity-prune` does the same by hand.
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
  shows the size of each database and a total (`mail:size`, `db:size`,
  `db:sizes`). The database page reads all database sizes in one helper call.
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
- **Panel users**: admins and operators. An admin can open WHM. An operator
  can use the user panel only. Hosting accounts are separate and stay on the
  Accounts page, so this page cannot change their role or remove their sites.
- **Activity log**: who changed what, with time and IP address.
- **phpMyAdmin**: on both panel ports at `/phpmyadmin`. An admin opens it
  with single sign-on from the admin home on port 2087. Other users open it
  with single sign-on too: the panel makes a temporary database user that can
  see only the databases of that account. An account with no database gets a
  message to create one first.
- **WHM feature search**: the search box in the WHM top bar filters the
  sidebar menu and the home page tiles on every WHM page. Press Enter to open
  the first match.
- **Suspended mail**: suspending an account also suspends its mailboxes.
  Postfix and Dovecot refuse them until the account is resumed.
- **End other sessions**: a password change changes the remember token and
  signs out every other panel session on the next click.
- **Subdomain HTTPS**: each subdomain has an Enable HTTPS button. It requests
  a Let's Encrypt certificate for the subdomain and reloads Apache.
- **Sign in as account**: an admin can open an account from the Manage menu
  on the Accounts page. A banner shows the session, and the Leave button
  returns to WHM. Both actions go to the activity log.
- **Account owner alerts**: near disk or bandwidth, a mailbox at 90% of its
  quota, an HTTPS certificate that ends within 21 days and a failed backup
  show on the account dashboard. Set `PANEL_OWNER_ALERTS_MAIL=true` to send
  new alerts to the account e-mail address too.
- **Cron output and Run now**: each cron job keeps its last run time, exit
  code and the last 20 KB of output. Run now starts the job at once.
- **Database backup keep and off-site copy**: database backups follow the
  keep days of the backup plan, and each backup has a Copy off-site button.
- **Two factor recovery codes**: when two factor login is on, the Security
  page makes 10 one-time codes. Each code works once at the login challenge.
  New codes replace the old ones, and turning two factor off clears them.
- **Git deployment**: the Websites menu has Git deployment. Each site has
  its own deploy key, and Save and deploy pulls a GitHub branch into the
  chosen folder.
- **Setup check**: the Websites page has a Setup check link. It checks DNS,
  HTTP, HTTPS and certificate days, site files, index file and the MX, SPF
  and DMARC records.
- **FTP cleanup**: removing an FTP login or suspending a site closes its open
  vsftpd sessions at once.
- **API token scopes and streaming downloads**: a token is read only or read
  and write. A read only token is refused on write routes. File manager
  downloads stream the file in parts instead of loading it into memory.
- **Backup limit**: each hosting package sets the number of site backups an
  account can keep. The Backups page shows the limit and refuses a new backup
  at the limit. The prune job also removes site backups above the limit.
- **Staging cleanup**: a staging copy shows a Staging copy badge, the days
  until removal and a Remove staging copy button. The daily job
  `panel:staging-prune` removes copies older than `PANEL_STAGING_KEEP_DAYS`
  (14 days by default). The live site stays.
- **Account removal cleanup**: terminating an account also removes its mail
  filters, mail domains, list members, spam rules, protections and calendar
  shares, and rebuilds the calendar rights file.
- **Calendar sharing**: a customer shares a calendar only with a mailbox of
  the same account. An admin can share across accounts.
- **DNS record checks**: the panel refuses a CNAME record next to another
  record with the same name, and refuses another record next to a CNAME. A
  second A or AAAA record with another address is saved with a note.
- **Password reset answer**: the forgot password page gives the same answer
  for every address, so it does not show if an account exists.
- **Admin two factor notice**: the WHM server home warns while the signed-in
  admin has two factor login off.
- **Disk quota notice**: the WHM server home warns while the disk quota is off.

## License and trial

A new install works for 14 days without a license key. The installer writes the
license settings to `.env` and starts the trial clock with
`php artisan panel:trial-start`. The start date is saved once, so an update
keeps the same end date. During the trial a notice shows the days left, and the
License page shows the trial end date.

After the trial the panel needs an active license from the FreeNetly billing
app: every signed-in page goes to the License page, and the API answers `403`.
A saved license key is checked before the trial. To start the trial again on a
test server, run `php artisan panel:trial-start --restart` as `www-data`. Set
`PANEL_TRIAL_DAYS=0` to turn the trial off, or `PANEL_LICENSE_REQUIRED=false`
to turn the whole license check off. Read `docs/license.md` for the steps and
the full list of settings.

## After install on a real server

1. Run `sudo /usr/local/share/freenetly/server-smoke-test.sh` and fix every
   `FAIL` line.
2. Turn on the disk quota: WHM, Accounts page, **Turn on the disk quota**. Then
   click **Apply the limits** once. The panel runs `panel:quota` each hour.
3. Save an off-site backup target: WHM, Backups, **Off-site target**. Use an S3
   or Backblaze B2 bucket. A backup on the same disk is not a safe copy.
4. Follow `docs/test-checklist.md`: all user panel pages and WHM pages on a
   phone and on a desktop, mail send and receive, backup restore, staging
   cleanup, one panel update and one rollback.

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

Add or change a panel admin with a password that you type (the command does
not generate one):

```sh
sudo -u www-data php /var/www/freenetly-panel/artisan panel:admin \
  --email=you@example.com --password='a long password'
```

For the admin panel, use a server user such as `root` and the server password.

Make a backup from the command line:

```sh
sudo -u www-data php /var/www/freenetly-panel/artisan panel:backup
```

### Panel certificate

The user panel (port 2083) and the WHM panel (port 2087) use the same
certificate in `/etc/ssl/freenetly/panel.crt`. The installer makes a
self-signed certificate for both ports. Browsers show a warning for it.

The installer tries a trusted Let's Encrypt certificate at the end when a host
name points to this server (`--panel-host=panel.example.com` or the server host
name). To try again later, open WHM → **Panel certificate** and use **Ask
Let's Encrypt** with a name that points to this server. The same page can read
an uploaded certificate and key. The certificate is used by both panel ports
and renews by itself.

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

### PHP versions and extensions

The installer adds PHP 5.6, 7.0, 7.1, 7.2, 7.3, 7.4, 8.0, 8.1, 8.2, 8.3, 8.4,
8.5 and 8.6 from packages.sury.org. Choose the version per site on the PHP
selector page. The panel itself keeps the PHP version of the operating system.

The selector reads the modules in `/etc/php/<version>/mods-available`. Install
a module package for a version, for example `apt-get install php8.3-redis`,
then reload the PHP selector page. A site can use the server default set or
turn modules on and off in its own set. The helper writes a private PHP-FPM
service for a site with its own set, on its own socket, and points the Apache
site at that socket. The site root, open_basedir and disabled shell functions
stay the same.

The installer puts the newest ionCube Loader on every PHP version that has a
loader: 5.6, 7.0 to 7.4 and 8.1 to 8.5. It shows as **ionCube Loader** in the
PHP selector extensions, so a site can turn it on or off. ionCube makes no
loader for PHP 8.0 and 8.6, so the selector does not offer it for those
versions.

The installer adds common modules: MySQLi, PDO MySQL, cURL, GD, mbstring, XML,
ZIP, Intl, BC Math, SQLite and SOAP.

On an existing server, admin panel > Packages has **Install PHP versions and
ionCube**. Running `sudo ./install.sh` again does the same.

### Uninstall

```sh
sudo ./uninstall.sh
```

This removes the panel and keeps website files, databases, phpMyAdmin and
backups. `--purge` also removes the panel files and the panel database.

## Off-site backup copy

After each full backup the panel can copy the file to another place. Save an
S3 or Backblaze B2 bucket on the Backups page (admin panel). The installer
adds `rclone`. The secret key is encrypted in the panel database and passed to
rclone in the environment, not on the command line.

The old command form still works when no target is saved. Run `rclone config`
once, then set the command in `.env`:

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

- `docs/test-checklist.md`: the test list for a real server after each release.
- `docs/license.md`: license activation, offline grace and the 14-day trial.
- `docs/disk-quota-plan.md`: how to enforce the disk limit on the file system.
- `docs/dns-and-email.md`: what DNS zones and e-mail mailboxes need.

## Before production use

- Run `sudo /usr/local/share/freenetly/server-smoke-test.sh` on the real
  server and fix every FAIL line before you open the panel to the internet.
- Do the list in `docs/test-checklist.md` on the real server.
- Turn on the disk quota and save an off-site backup target (see "After install
  on a real server").
- Replace the self-signed panel certificate with a trusted one.
- Review the sudoers rule and the helper script yourself.
- Keep `APP_DEBUG=false` (the installer sets it).
- Test a restore before you trust the backups.

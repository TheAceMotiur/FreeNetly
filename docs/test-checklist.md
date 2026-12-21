# Test checklist for a real server

Run this list after each release, on a test server or a small real server.
A check that fails is a reason to stop and look in the panel log.

## First checks

1. Run `sudo /usr/local/share/freenetly/server-smoke-test.sh` and fix every
   `FAIL` line.
2. Open `https://SERVER:2087` and sign in with the server user and the
   server password.
3. Open the License page and look at the trial end date or the active license.
4. Look at the WHM server home. The two factor notice stays until the admin
   turns on two factor login. The disk quota notice stays until quota is on.

## User panel (port 2083) on a phone and on a desktop

Check each page in the sidebar. Use the mobile menu button and the desktop
sidebar. The menu must open, close and show the active group.

- Tools home page and the search box.
- E-mail: list, create a mailbox, open the Webmail button, filters, forwarding,
  autoresponder, calendars sharing.
- Files: file manager (list, upload, edit, delete) and Backups (make, download,
  restore, delete).
- FTP: list, add, reset password.
- Database: list, add, backup, download database backup.
- Domains: DNS zone settings (add, edit, delete a record), subdomains, parked
  domains, redirects.
- Websites: enable HTTPS, backup, make a staging copy, push it to live, remove
  the staging copy.
- WordPress: install page and the task result.
- Account: details, activity, API tokens, Security, License.

## User panel behaviour

- Log in with the account username and with the account e-mail.
- Wrong password and wrong two factor code show a clear error.
- "Forgot password" sends a reset link to a real mailbox. The page shows the
  same answer for a known and for an unknown address.
- Change the password. Other sessions end.
- On the Account page, the limits match the package: websites, databases, FTP,
  mailboxes, aliases, and site backups.
- Make site backups until the package limit. The next one is refused with a
  clear message.
- Open the Webmail button. Roundcube opens the mailbox without a password
  prompt. The link has only a short code, and it works once. A second use asks
  for the password.
- Create a calendar share to a mailbox of the same account. A share to a
  mailbox of another account is refused.
- Add a CNAME record where another record has the same name. The panel refuses
  it. Add a second A record with another address. The panel saves it and shows
  a note. Try to add or rename a record to `ns1` or `ns2` A. The panel refuses.

## WHM (port 2087)

- Server home, tool search, each group page.
- Accounts: create an account, suspend it, resume it, terminate it.
- Terminate a test account that has a mailbox, a filter, a mailing list, a
  calendar share, a database and a website. Check that no row for it stays in
  the tables `mail_filters`, `mail_lists`, `mail_list_members`, `mail_domains`,
  `mail_filter_rules`, `mail_protections`, `dav_shares` and `mailboxes`.
- Hosting packages: add a package with 2 site backups. Edit it. Check that the
  package table shows the backups column.
- DNS zones: add and edit records. The same CNAME checks apply.
- E-mail: Email Accounts, Webmail button, Mail delivery, Email Deliverability.
- Backups: Create full backup. Click "Check". Run the restore test. Copy one
  backup off-site. Set the backup plan.
- Services, Terminal, PHP selector, Software packages, Panel log, Activity log.
- Administrator security: turn two factor on and check that the notice on the
  server home goes away.

## Server jobs and update

- Run `sudo -u www-data php /var/www/freenetly-panel/artisan panel:staging-prune`
  and check that only old staging copies are removed.
- Run `sudo -u www-data php /var/www/freenetly-panel/artisan panel:backup-schedule`
  and check the new full backup in `/var/backups/freenetly`.
- Update the panel from the Panel update page. Then click "Go back" once and
  check that the panel works on the older version.
- `sudo systemctl status freenetly-queue` is active, and `schedule:run` is in
  the crontab of `www-data`.
- Mail send and receive: send a message from one mailbox to another. Send one
  to an outside address. Check the spam folder and the mail log.

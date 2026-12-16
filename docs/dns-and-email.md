# DNS and e-mail: what the work needs

This is the largest missing part of a cPanel-like panel. It is a separate
project, not a small page.

## DNS

Two ways to do it. Pick one before the code starts.

### A. Local DNS server (full control)

- Install BIND 9 or PowerDNS.
- One zone file per domain under a fixed folder.
- New helper actions: `dns:zone:add`, `dns:record:set`, `dns:record:delete`,
  `dns:zone:reload`. Every value is checked: name, type, TTL, target.
- A zone editor page: A, AAAA, CNAME, MX, TXT, SRV, NS.
- Safety: no zone transfer to the world, a rate limit on changes, a test of the
  zone before reload, and a backup of every zone file.
- Glue records and PTR records for the server's own IP.
- DNSSEC: Manage DNSSEC turns on BIND inline signing for a zone and shows the DS record for the registrar. BIND keeps the keys in `/etc/bind/freenetly/keys/<domain>`.
- Work: about 1 to 2 weeks, plus a test plan with `dig`.

### B. External DNS provider (less server work)

- Keep DNS at Cloudflare or a similar provider.
- The panel stores an API token and writes records through the provider API.
- The helper script is not needed for DNS.
- Work: about 3 to 5 days for one provider, plus token storage that is
  encrypted and limited in scope.

Either way, add a DNS check to the alert command: a domain that does not point
to this server cannot get a certificate.

## E-mail

A mail server is a group of services, not one package.

- **Postfix** for SMTP, **Dovecot** for IMAP and POP3.
- Virtual mailboxes in MariaDB: domains, mailboxes, aliases, forwarders,
  catch-all, quotas.
- **DKIM** keys per domain, plus SPF and DMARC records in the DNS part.
- TLS certificates for `mail.<domain>`, renewed by certbot.
- **Webmail**: Roundcube on its own vhost.
- **Spam and virus**: rspamd and ClamAV. This needs memory and tuning.
- **Queue and logs**: a page for the mail queue, and alerts for a growing queue.
- **Backups**: mailboxes are files; include them in the backup set.

Panel work: mailbox list, create, delete, quota, alias, forwarder, catch-all,
DKIM key view, and a "mail client settings" panel. Work: about 3 to 6 weeks
with tests.

## Big risks to check first

- Many internet providers block port 25. Check with your provider before you
  promise outgoing mail.
- A new IP has no mail reputation. Use a relay (for example a paid SMTP relay)
  for the first months.
- The server needs a correct PTR record. Ask the provider to set it.
- Mail storage grows fast. Set quotas and watch the disk.

## Suggested order

1. DNS, option B (provider API) if you need it soon.
2. Mail relay for outgoing mail only. The panel stores SMTP settings.
3. Local mailboxes with Postfix and Dovecot.
4. Spam filter, webmail, DKIM, and monitoring.

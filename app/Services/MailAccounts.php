<?php

namespace App\Services;

use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\User;
use App\Models\Website;
use RuntimeException;

/**
 * Mailboxes live in MariaDB. Postfix and Dovecot read the same tables, so a
 * new mailbox works at once. The helper makes the Maildir folder.
 */
class MailAccounts
{
    public function __construct(
        private readonly PanelHelper $helper,
        private readonly DnsZones $dns,
    ) {}

    public function create(User $user, Website $website, string $local, string $password, int $quota): Mailbox
    {
        $email = $local.'@'.$website->domain;

        $mailbox = Mailbox::create([
            'website_id' => $website->id,
            'user_id' => $user->id,
            'email' => $email,
            'password' => $this->hash($password),
            // The webmail sign-on needs the clear password. It is encrypted.
            'webmail_password' => $password,
            'quota_mb' => $quota,
            'active' => true,
        ]);

        try {
            $this->helper->run('mail:create', $email);
        } catch (RuntimeException $exception) {
            $mailbox->delete();

            throw $exception;
        }

        $this->publishDns($website);

        return $mailbox;
    }

    /**
     * Postfix and Dovecot read the hash from this table, so the new password
     * works at once and the mail stays in place.
     */
    public function changePassword(Mailbox $mailbox, string $password): void
    {
        $mailbox->update([
            'password' => $this->hash($password),
            'webmail_password' => $password,
        ]);
    }

    /**
     * Dovecot reads the quota from this table, so the new size limit is used
     * at once. The mail on disk does not change.
     */
    public function changeQuota(Mailbox $mailbox, int $quota): void
    {
        $mailbox->update(['quota_mb' => $quota]);
    }

    public function delete(Mailbox $mailbox): void
    {
        $this->helper->run('mail:delete', $mailbox->email);
        $mailbox->delete();
    }

    public function addAlias(User $user, Website $website, string $local, string $destination): MailAlias
    {
        $alias = MailAlias::create([
            'website_id' => $website->id,
            'user_id' => $user->id,
            'alias' => $local.'@'.$website->domain,
            'destination' => $destination,
        ]);

        $this->publishDns($website);

        return $alias;
    }

    /**
     * The catch-all address of a domain. Postfix reads the alias "@domain"
     * and sends every unknown address of that domain to the destination.
     */
    public function setCatchAll(Website $website, int $userId, string $destination): MailAlias
    {
        $alias = '@'.$website->domain;

        $row = MailAlias::updateOrCreate(
            ['alias' => $alias],
            ['website_id' => $website->id, 'user_id' => $userId, 'destination' => $destination],
        );

        $this->publishDns($website);

        return $row;
    }

    /**
     * A mail domain needs an MX record, an SPF record and a DMARC record.
     * A DNS problem must not stop the mailbox, so failures are only logged.
     */
    private function publishDns(Website $website): void
    {
        try {
            $zone = $this->dns->createIfMissing($website->domain);
            $records = [
                ['name' => 'mail', 'type' => 'A', 'content' => $zone->ip, 'priority' => null],
                ['name' => '@', 'type' => 'MX', 'content' => 'mail.'.$website->domain, 'priority' => 10],
                ['name' => '@', 'type' => 'TXT', 'content' => 'v=spf1 a mx ~all', 'priority' => null],
                ['name' => '_dmarc', 'type' => 'TXT', 'content' => 'v=DMARC1; p=none', 'priority' => null],
            ];

            $changed = false;

            foreach ($records as $record) {
                $query = $zone->records()
                    ->where('name', $record['name'])
                    ->where('type', $record['type']);

                // A site often already has a TXT record for another service.
                // Only an SPF or DMARC record with the right prefix counts.
                if ($record['type'] === 'TXT') {
                    $prefix = str_starts_with($record['content'], 'v=spf1')
                        ? 'v=spf1'
                        : (str_starts_with($record['content'], 'v=DMARC1') ? 'v=DMARC1' : '');

                    if ($prefix !== '') {
                        $query->where('content', 'like', $prefix.'%');
                    }
                }

                if ($query->exists()) {
                    continue;
                }

                $zone->records()->create($record + ['ttl' => 3600]);
                $changed = true;
            }

            if ($changed) {
                $this->dns->sync($zone);
            }
        } catch (RuntimeException $exception) {
            report($exception);
        }
    }

    /**
     * Dovecot reads the hash with the SHA512-CRYPT scheme.
     */
    private function hash(string $password): string
    {
        return crypt($password, '$6$'.bin2hex(random_bytes(8)));
    }
}

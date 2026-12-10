<?php

namespace App\Services;

use App\Models\DnsZone;
use App\Models\HostTask;
use App\Models\MailAccount;
use App\Models\MailDomain;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Builds the Postfix virtual mailbox map and the Dovecot user file for one
 * account, keeps them in storage, and queues one task to install and reload.
 */
class MailProvisioner
{
    public function __construct(private readonly HostTaskService $tasks) {}

    /**
     * @return array{virtual: string, dovecot: string, sieve: array<string, string>, spam: array<int, string>, spam_score: float}
     */
    public function lines(User $owner): array
    {
        $mailboxes = MailAccount::query()
            ->where('user_id', $owner->id)
            ->orderBy('email')
            ->get();

        $virtual = [];
        $dovecot = [];
        $sieve = [];
        $spam = [];

        foreach ($mailboxes as $mailbox) {
            if ($mailbox->forwarder || ($mailbox->forward_to !== null && $mailbox->forward_to !== '')) {
                $virtual[] = $mailbox->email.' '.$mailbox->forward_to;

                continue;
            }

            $virtual[] = $mailbox->email.' '.$owner->username.'/'.$mailbox->email.'/Maildir/';
            $dovecot[] = sprintf(
                '%s:{PLAIN}%s:5000:5000::/home/%s/mail/%s::%s',
                $mailbox->email,
                $this->plainPassword($mailbox),
                $owner->username,
                $mailbox->email,
                $this->dovecotExtras($mailbox),
            );

            $requires = [];
            $rules = [];

            if (filled($mailbox->autoresponder)) {
                $requires[] = 'vacation';
                $rules[] = $this->autoresponder($mailbox);
            }

            if ($mailbox->spam_filter) {
                $requires = array_merge($requires, ['fileinto', 'comparator-i;ascii-numeric', 'relational']);
                $rules[] = $this->spamRule($mailbox);
                $spam[] = $mailbox->email;
            }

            if ($rules !== []) {
                $sieve[$mailbox->email] = 'require '.$this->sieveList($requires).";\n".implode("\n", $rules);
            }
        }

        foreach ($this->catchAll($owner) as $email => $target) {
            $virtual[] = $email.' '.$target;
        }

        return [
            'virtual' => $virtual === [] ? '' : implode("\n", $virtual)."\n",
            'dovecot' => $dovecot === [] ? '' : implode("\n", $dovecot)."\n",
            'sieve' => $sieve,
            'spam' => $spam,
            'spam_score' => $this->requiredScore($mailboxes),
        ];
    }

    /**
     * The quota rule makes Dovecot refuse mail above the mailbox quota, so the
     * panel quota is the one the mail server enforces.
     */
    private function dovecotExtras(MailAccount $mailbox): string
    {
        $extras = 'userdb_mail=maildir:~/Maildir';
        $quota = (int) $mailbox->quota_mb;

        if ($quota > 0) {
            $extras .= ' userdb_quota_rule=*:storage='.$quota.'M';
        }

        return $extras;
    }

    /**
     * SpamAssassin reads one preference file per account. Take the strictest
     * mailbox score, so a message that one mailbox would hold is marked for
     * all of them; the panel then decides per mailbox.
     *
     * @param  Collection<int, MailAccount>  $mailboxes
     */
    private function requiredScore($mailboxes): float
    {
        $scores = $mailboxes
            ->filter(fn (MailAccount $mailbox): bool => (bool) $mailbox->spam_filter)
            ->map(fn (MailAccount $mailbox): int => max(1, min(20, (int) ($mailbox->spam_score ?: 5))));

        return $scores->isEmpty() ? 5.0 : (float) $scores->min();
    }

    /**
     * @return array<string, string>
     */
    private function catchAll(User $owner): array
    {
        return MailDomain::query()
            ->where('user_id', $owner->id)
            ->whereNotNull('catch_all')
            ->get()
            ->mapWithKeys(fn (MailDomain $domain): array => ['@'.$domain->domain => (string) $domain->catch_all])
            ->all();
    }

    /**
     * A Sieve script that answers every message while the sender is unknown.
     */
    private function autoresponder(MailAccount $mailbox): string
    {
        $subject = $mailbox->autoresponder_subject ?: 'Away from my mailbox';
        $message = wordwrap((string) $mailbox->autoresponder, 72, "\r\n") ?: '';

        return implode("\n", [
            'vacation',
            '  :subject '.$this->sieveString($subject),
            '  :days 1',
            '  '.$this->sieveString($message).';',
            '',
        ]);
    }

    /**
     * A message that passes the score of this one mailbox moves to Junk. The
     * header comes from SpamAssassin, so each mailbox keeps its own score.
     */
    private function spamRule(MailAccount $mailbox): string
    {
        $score = max(1, min(20, (int) ($mailbox->spam_score ?: 5)));

        return implode("\n", [
            'if header :value "ge" :comparator "i;ascii-numeric" "X-Spam-Score" "'.$score.'" {',
            '  fileinto "Junk";',
            '  stop;',
            '}',
            '',
        ]);
    }

    /**
     * @param  array<int, string>  $names
     */
    private function sieveList(array $names): string
    {
        return '['.implode(', ', array_map(static fn (string $name): string => '"'.$name.'"', array_values(array_unique($names)))).']';
    }

    private function sieveString(string $value): string
    {
        return '"'.str_replace(['\\', '"', "\r", "\n"], ['\\\\', '\\"', '', '\\n'], $value).'"';
    }

    /**
     * @return array{virtual: string, dovecot: string, sieve: array<string, string>, spam: string|false}
     */
    public function write(User $owner): array
    {
        $directory = storage_path((string) config('panel.mail.directory').'/'.$owner->username);

        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        $lines = $this->lines($owner);
        $virtualPath = $directory.'/virtual_mailbox_maps';
        $dovecotPath = $directory.'/dovecot_users';

        file_put_contents($virtualPath, $lines['virtual']);
        file_put_contents($dovecotPath, $lines['dovecot']);

        $sievePaths = [];

        foreach ($lines['sieve'] as $email => $script) {
            $scriptPath = $directory.'/sieve/'.$email.'.sieve';

            if (! is_dir(dirname($scriptPath))) {
                mkdir(dirname($scriptPath), 0750, true);
            }

            file_put_contents($scriptPath, $script);
            $sievePaths[$email] = $scriptPath;
        }

        $spamPath = false;

        if ($lines['spam'] !== []) {
            $spamPath = $directory.'/spam_user_prefs';
            file_put_contents($spamPath, implode("\n", [
                'required_score '.number_format($lines['spam_score'], 1, '.', ''),
                'rewrite_header Subject [SPAM]',
                'add_header all Status _YESNO_, score=_SCORE_ required=_REQD_',
                '',
            ]));
        }

        return ['virtual' => $virtualPath, 'dovecot' => $dovecotPath, 'sieve' => $sievePaths, 'spam' => $spamPath];
    }

    public function apply(User $owner): HostTask
    {
        $paths = $this->write($owner);

        $command = 'install -m 640 '.escapeshellarg($paths['virtual']).' '.escapeshellarg((string) config('panel.mail.virtual_map'))
            .' && install -m 640 '.escapeshellarg($paths['dovecot']).' '.escapeshellarg((string) config('panel.mail.dovecot_passwd'));

        foreach ($paths['sieve'] as $email => $script) {
            $target = '/home/'.$owner->username.'/mail/'.$email.'/sieve/managesieve.sieve';
            $command .= ' && install -d -m 750 '.escapeshellarg(dirname($target))
                .' && install -m 640 '.escapeshellarg($script).' '.escapeshellarg($target)
                .' && sievec '.escapeshellarg($target);
        }

        if (is_string($paths['spam'])) {
            $target = '/home/'.$owner->username.'/.spamassassin/user_prefs';
            $command .= ' && install -d -m 750 '.escapeshellarg(dirname($target))
                .' && install -m 640 '.escapeshellarg($paths['spam']).' '.escapeshellarg($target);
        }

        $command .= ' && '.config('panel.mail.reload');

        return $this->tasks->queue(
            $owner,
            'mail',
            'Write the mail maps and reload the mail services for '.$owner->username,
            $command,
        );
    }

    /**
     * Create a DKIM key for the zone and return the TXT value for the selector.
     * Returns null when OpenSSL cannot make a key on this host.
     */
    public function dkim(DnsZone $zone): ?string
    {
        try {
            [$key, $config] = $this->newKey();

            if ($key === false || ! openssl_pkey_export($key, $private, null, $config === null ? [] : ['config' => $config])) {
                return null;
            }

            $details = openssl_pkey_get_details($key);

            if (! is_array($details) || ! isset($details['key'])) {
                return null;
            }

            $public = preg_replace('/-----[^-]+-----|\s+/', '', $details['key']) ?? '';

            $directory = storage_path((string) config('panel.mail.directory').'/dkim');

            if (! is_dir($directory)) {
                mkdir($directory, 0750, true);
            }

            file_put_contents($directory.'/'.$zone->domain.'.key', $private);
            $zone->records()->create([
                'name' => 'default._domainkey',
                'type' => 'TXT',
                'content' => 'v=DKIM1; k=rsa; p='.$public,
                'ttl' => 3600,
            ]);

            return 'v=DKIM1; k=rsa; p='.$public;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Some PHP builds ship no default openssl.cnf, so a plain call fails on
     * Windows. Try the usual config paths before giving up. The same config is
     * needed again when the key is exported.
     *
     * @return array{0: \OpenSSLAsymmetricKey|false, 1: string|null}
     */
    private function newKey(): array
    {
        $options = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];

        $key = openssl_pkey_new($options);

        if ($key !== false) {
            return [$key, null];
        }

        $candidates = array_filter([
            getenv('OPENSSL_CONF') ?: null,
            dirname(PHP_BINARY).'/extras/ssl/openssl.cnf',
            'C:/php/extras/ssl/openssl.cnf',
            '/etc/ssl/openssl.cnf',
        ]);

        foreach ($candidates as $config) {
            if (! is_file((string) $config)) {
                continue;
            }

            $key = openssl_pkey_new($options + ['config' => $config]);

            if ($key !== false) {
                return [$key, (string) $config];
            }
        }

        return [false, null];
    }

    private function plainPassword(MailAccount $mailbox): string
    {
        try {
            return (string) $mailbox->password;
        } catch (\Throwable) {
            return '';
        }
    }
}

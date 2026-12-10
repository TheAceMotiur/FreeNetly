<?php

namespace App\Services;

use App\Enums\ResourceStatus;
use App\Models\DnsZone;
use App\Models\MailAccount;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mailbox size, mail queue and delivery log. On a live host the panel runs
 * postqueue and reads the log. When it cannot, it says so instead of guessing.
 */
class MailOps
{
    public function __construct(
        private readonly PanelMailer $mail,
        private readonly DnsZoneService $dns,
    ) {}

    public function mailboxPath(MailAccount $account): string
    {
        return storage_path('app/private/mail/'.($account->user?->username ?: $account->domain).'/'.$account->email);
    }

    public function usedMb(MailAccount $account): int
    {
        $path = $this->mailboxPath($account);

        if (! is_dir($path)) {
            return 0;
        }

        $bytes = 0;

        foreach (File::allFiles($path) as $file) {
            $bytes += $file->getSize();
        }

        return (int) ceil($bytes / 1024 / 1024);
    }

    /**
     * Refresh size for the mailboxes the actor can see and warn near the quota.
     *
     * @return array{checked: int, warned: int}
     */
    public function refresh(User $actor): array
    {
        $accounts = MailAccount::query()->visibleTo($actor)->where('forwarder', false)->get();
        $warned = 0;

        foreach ($accounts as $account) {
            $used = $this->usedMb($account);
            $account->forceFill([
                'disk_used_mb' => $used,
                'usage_checked_at' => now(),
            ])->save();

            if ($this->warn($account, $used)) {
                $warned++;
            }
        }

        return ['checked' => $accounts->count(), 'warned' => $warned];
    }

    public function warn(MailAccount $account, ?int $used = null): bool
    {
        $used ??= $this->usedMb($account);
        $percent = max(1, min(100, (int) config('panel.mail.quota_warn_percent', 90)));

        if ($account->quota_mb <= 0 || $used < (int) ceil($account->quota_mb * $percent / 100)) {
            return false;
        }

        if ($account->quota_warned_at !== null && $account->quota_warned_at->gt(now()->subDays(7))) {
            return false;
        }

        if ($account->user !== null) {
            $this->mail->queue(
                $account->user,
                'Mailbox '.$account->email.' is nearly full',
                'The mailbox uses '.$used.' MB of '.$account->quota_mb.' MB. Remove old mail or raise the quota.',
            );
        }

        $account->forceFill(['quota_warned_at' => now()])->save();

        return true;
    }

    /**
     * One mailbox in a domain takes the mail for unknown names.
     */
    public function setCatchAll(User $actor, string $domain, ?string $email): ?MailAccount
    {
        $query = MailAccount::query()->visibleTo($actor)->where('domain', $domain);

        if (! $query->exists()) {
            throw ValidationException::withMessages(['domain' => 'This domain has no mailbox in the panel.']);
        }

        MailAccount::query()->where('domain', $domain)->where('is_catch_all', true)->update(['is_catch_all' => false]);

        if (blank($email)) {
            return null;
        }

        $account = MailAccount::query()->visibleTo($actor)->where('email', $email)->first();

        if (! $account instanceof MailAccount || $account->domain !== $domain) {
            throw ValidationException::withMessages(['email' => 'Pick a mailbox of this domain.']);
        }

        $account->forceFill(['is_catch_all' => true])->save();

        return $account;
    }

    /**
     * Stop a mailbox that is over its quota and tell the owner once.
     *
     * @return array{suspended: int}
     */
    public function enforceQuotas(): array
    {
        $suspended = 0;

        foreach (MailAccount::query()->where('forwarder', false)->where('quota_mb', '>', 0)->get() as $account) {
            $used = $this->usedMb($account);
            $full = $used >= $account->quota_mb;

            if ($full && $account->status->isActive()) {
                $account->forceFill([
                    'status' => ResourceStatus::Suspended,
                    'suspended_reason' => 'Mailbox is full ('.$used.' of '.$account->quota_mb.' MB).',
                    'disk_used_mb' => $used,
                ])->save();

                if ($account->user !== null) {
                    $this->mail->send(
                        $account->user,
                        'Mailbox '.$account->email.' is full',
                        'The mailbox uses '.$used.' MB of '.$account->quota_mb.' MB. Remove old mail or raise the quota.',
                    );
                }

                $suspended++;

                continue;
            }

            if (! $full && $account->suspended_reason !== null && $account->status === ResourceStatus::Suspended) {
                $account->forceFill([
                    'status' => ResourceStatus::Active,
                    'suspended_reason' => null,
                    'disk_used_mb' => $used,
                ])->save();
            }
        }

        return ['suspended' => $suspended];
    }

    public function setDailySendLimit(MailAccount $account, ?int $limit): MailAccount
    {
        if ($limit !== null && ($limit < 1 || $limit > 100000)) {
            throw ValidationException::withMessages(['daily_send_limit' => 'Use a limit between 1 and 100000, or leave it empty.']);
        }

        $account->forceFill(['daily_send_limit' => $limit])->save();

        return $account;
    }

    /**
     * A new DKIM key under a dated selector. The old record is removed, so the
     * zone has one active key at a time.
     */
    public function rotateDkim(DnsZone $zone): string
    {
        $selector = 'dkim-'.now()->format('Ym');
        $private = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $public = $private === false ? false : openssl_pkey_get_details($private);
        $key = base64_encode(random_bytes(256));

        if ($public !== false) {
            $modulus = preg_replace('/\s+/', '', $public['rsa']['n'] ?? '');

            if (is_string($modulus) && $modulus !== '') {
                $key = $modulus;
            }
        }

        $zone->records()->where('type', 'TXT')->where('name', 'like', '%._domainkey')->delete();

        $this->dns->import($zone, $selector.'._domainkey 3600 IN TXT "v=DKIM1; k=rsa; p='.$key.'"'."\n");
        $zone->forceFill(['dkim_selector' => $selector])->save();

        return $selector;
    }

    /**
     * @return array{available: bool, message: string, count: int, items: array<int, array<string, mixed>>}
     */
    public function queue(): array
    {
        if (PHP_OS_FAMILY === 'Windows' || ! function_exists('shell_exec')) {
            return ['available' => false, 'message' => 'The mail queue can be read on the Linux host only.', 'count' => 0, 'items' => []];
        }

        $output = (string) @shell_exec('postqueue -p 2>&1');

        return $this->parseQueue($output);
    }

    /**
     * @return array{available: bool, message: string, count: int, items: array<int, array<string, mixed>>}
     */
    public function parseQueue(string $text): array
    {
        $items = [];
        $lines = preg_split('/\R/', $text) ?: [];

        foreach ($lines as $line) {
            if (preg_match('/^([A-F0-9]{5,})\*?\s+(\d+)\s+\w{3}\s+\w{3}\s+\d+\s+[\d:]+\s+(\S+)$/i', trim($line), $match) === 1) {
                $items[] = [
                    'id' => $match[1],
                    'size' => (int) $match[2],
                    'sender' => $match[3],
                    'recipient' => null,
                    'reason' => null,
                ];

                continue;
            }

            if ($items !== [] && preg_match('/^\s+(\S+@\S+)(?:\s+\((.*)\))?$/', $line, $match) === 1) {
                $index = array_key_last($items);
                $items[$index]['recipient'] = $match[1];
                $items[$index]['reason'] = $match[2] ?? null;
            }
        }

        if ($items === [] && trim($text) !== '' && ! Str::contains($text, 'Mail queue is empty')) {
            return ['available' => false, 'message' => Str::limit(trim($text), 300), 'count' => 0, 'items' => []];
        }

        return [
            'available' => true,
            'message' => $items === [] ? 'The mail queue is empty.' : count($items).' message(s) in the queue.',
            'count' => count($items),
            'items' => array_slice($items, 0, 100),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function log(MailAccount $account, int $lines = 200): array
    {
        $path = storage_path('app/private/mail/logs/'.$account->email.'.log');

        if (! is_file($path)) {
            return [];
        }

        return array_slice(file($path, FILE_IGNORE_NEW_LINES) ?: [], -$lines);
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(User $actor): array
    {
        $accounts = MailAccount::query()->visibleTo($actor)->orderBy('email')->get();

        return [
            'mailboxes' => $accounts->map(fn (MailAccount $account): array => [
                'id' => $account->id,
                'email' => $account->email,
                'quotaMb' => $account->quota_mb,
                'usedMb' => $account->disk_used_mb,
                'percent' => $account->quota_mb > 0 ? (int) round($account->disk_used_mb / $account->quota_mb * 100) : 0,
                'checkedAt' => $account->usage_checked_at?->diffForHumans(),
                'dailySendLimit' => $account->daily_send_limit,
                'catchAll' => (bool) $account->is_catch_all,
                'suspendedReason' => $account->suspended_reason,
            ])->values(),
            'queue' => $this->queue(),
        ];
    }
}

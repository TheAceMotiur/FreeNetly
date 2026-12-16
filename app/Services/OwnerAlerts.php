<?php

namespace App\Services;

use App\Models\AccountAlert;
use App\Models\Mailbox;
use App\Models\Subdomain;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Alerts that belong to one hosting account. The account owner sees them on
 * the dashboard. PANEL_OWNER_ALERTS_MAIL=true also sends new alerts by e-mail.
 */
class OwnerAlerts
{
    private const MANAGED = ['disk', 'bandwidth', 'mailbox_', 'https_'];

    public function __construct(
        private readonly AccountUsage $usage,
        private readonly StorageUsage $storage,
        private readonly SiteCertificates $certificates,
    ) {}

    /**
     * Rebuild the managed alerts of every hosting account.
     */
    public function refresh(bool $mail = true): void
    {
        $certificates = [];

        try {
            $certificates = $this->certificates->list();
        } catch (Throwable) {
            $certificates = [];
        }

        foreach (User::whereNotNull('package_id')->get() as $user) {
            $wanted = [];

            try {
                $summary = $this->usage->summary($user);

                foreach (['disk', 'bandwidth'] as $key) {
                    $row = $summary[$key] ?? null;

                    if ($row === null || $row['percent'] < 90) {
                        continue;
                    }

                    $wanted[$key] = [
                        'level' => $row['percent'] >= 100 ? 'crit' : 'warn',
                        'text' => $row['label'].' is at '.$row['percent'].'% ('.$row['used'].' of '.$row['limit'].').',
                    ];
                }
            } catch (Throwable) {
                // Keep the other alerts when one check cannot run.
            }

            foreach ($this->mailboxes($user) as $mailbox) {
                $used = $this->storage->mailboxBytes($mailbox->email);
                $limit = (int) $mailbox->quota_mb * 1024 * 1024;

                if ($limit <= 0 || $used < $limit * 0.9) {
                    continue;
                }

                $percent = min(100, (int) round($used / $limit * 100));
                $wanted['mailbox_'.$mailbox->id] = [
                    'level' => $used >= $limit ? 'crit' : 'warn',
                    'text' => 'The mailbox '.$mailbox->email.' is at '.$percent.'% of its quota ('
                        .SystemInfo::formatBytes($used).' of '.SystemInfo::formatBytes($limit).').',
                ];
            }

            $domains = Website::where('user_id', $user->id)->pluck('domain')
                ->merge(Subdomain::where('user_id', $user->id)->pluck('domain'))
                ->unique()
                ->all();

            foreach ($certificates as $certificate) {
                if (! in_array($certificate['domain'], $domains, true)) {
                    continue;
                }

                $days = (int) $certificate['days'];

                if (! $certificate['present'] || $days < 0) {
                    $wanted['https_'.$certificate['domain']] = [
                        'level' => 'crit',
                        'text' => 'The HTTPS certificate of '.$certificate['domain'].' cannot be read.',
                    ];
                } elseif ($days < 21) {
                    $wanted['https_'.$certificate['domain']] = [
                        'level' => $days < 7 ? 'crit' : 'warn',
                        'text' => 'The HTTPS certificate of '.$certificate['domain'].' ends in '.$days.' days.',
                    ];
                }
            }

            $this->save($user, $wanted, $mail);
        }
    }

    /**
     * Add or replace one event alert, for example a failed backup.
     */
    public static function setEvent(User $user, string $key, string $level, string $text): AccountAlert
    {
        $existing = AccountAlert::where('user_id', $user->id)->where('key', $key)->first();
        $changed = $existing === null || $existing->level !== $level || $existing->text !== $text;
        $values = ['level' => $level, 'text' => $text];

        if ($changed) {
            $values['emailed_at'] = null;
        }

        $row = AccountAlert::updateOrCreate(
            ['user_id' => $user->id, 'key' => $key],
            $values,
        );

        if ($changed) {
            self::mailNew($user, [$row]);
        }

        return $row;
    }

    public static function clearEvent(User $user, string $key): void
    {
        AccountAlert::where('user_id', $user->id)->where('key', $key)->delete();
    }

    /**
     * @return list<AccountAlert>
     */
    public static function forUser(User $user): array
    {
        return AccountAlert::where('user_id', $user->id)
            ->orderByRaw("CASE WHEN level = 'crit' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * @return iterable<Mailbox>
     */
    private function mailboxes(User $user): iterable
    {
        $siteIds = Website::where('user_id', $user->id)->pluck('id')->all();

        return Mailbox::where('user_id', $user->id)
            ->when($siteIds !== [], fn ($query) => $query->orWhereIn('website_id', $siteIds))
            ->get();
    }

    /**
     * @param  array<string, array{level: string, text: string}>  $wanted
     */
    private function save(User $user, array $wanted, bool $mail): void
    {
        $existing = AccountAlert::where('user_id', $user->id)->get();

        foreach ($existing as $row) {
            $managed = false;

            foreach (self::MANAGED as $prefix) {
                if ($row->key === $prefix || str_starts_with($row->key, $prefix)) {
                    $managed = true;
                    break;
                }
            }

            if ($managed && ! array_key_exists($row->key, $wanted)) {
                $row->delete();
            }
        }

        $fresh = [];

        foreach ($wanted as $key => $alert) {
            $existingRow = AccountAlert::where('user_id', $user->id)->where('key', $key)->first();
            $changed = $existingRow === null
                || $existingRow->level !== $alert['level']
                || $existingRow->text !== $alert['text'];
            $values = ['level' => $alert['level'], 'text' => $alert['text']];

            if ($changed) {
                $values['emailed_at'] = null;
            }

            $row = AccountAlert::updateOrCreate(
                ['user_id' => $user->id, 'key' => $key],
                $values,
            );

            if ($changed || $row->emailed_at === null) {
                $fresh[] = $row;
            }
        }

        if (! $mail) {
            return;
        }

        self::mailNew($user, $fresh);
    }

    /**
     * E-mail new alerts once when PANEL_OWNER_ALERTS_MAIL is on.
     *
     * @param  list<AccountAlert>  $rows
     */
    private static function mailNew(User $user, array $rows): void
    {
        if ($rows === [] || ! (bool) config('panel.owner_alerts_mail', false)
            || config('mail.default') === 'log') {
            return;
        }

        $fresh = array_values(array_filter($rows, fn (AccountAlert $row): bool => $row->emailed_at === null));

        if ($fresh === []) {
            return;
        }

        $lines = array_map(fn (AccountAlert $row): string => ucfirst($row->level).': '.$row->text, $fresh);

        try {
            Mail::raw("FreeNetly account alerts:\n\n".implode("\n", $lines), function ($message) use ($user, $lines) {
                $message->to($user->email)->subject('FreeNetly: '.count($lines).' account alert(s)');
            });

            foreach ($fresh as $row) {
                $row->update(['emailed_at' => now()]);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}

<?php

namespace App\Support;

use App\Exceptions\IntegrationException;
use App\Models\HostingAccount;
use App\Services\FreeNetlyClient;
use Illuminate\Database\Eloquent\Collection;

/**
 * Checks hosting disk usage and emails the customer when an account reaches
 * 80% and 90% of its limit. Data comes from the hosting panel.
 */
class UsageAlerts
{
    public const WARN = 80;

    public const HIGH = 90;

    /**
     * Refresh disk usage from the panel and send the needed alerts.
     *
     * @return array{checked: int, alerts: int, near_limit: int}
     */
    public static function run(?FreeNetlyClient $freenetly = null): array
    {
        $freenetly ??= app(FreeNetlyClient::class);
        $result = ['checked' => 0, 'alerts' => 0, 'near_limit' => 0];

        $accounts = HostingAccount::with('user')->where('status', 'active')->get();

        if ($accounts->isEmpty()) {
            return $result;
        }

        // Read disk usage from every panel that holds accounts.
        foreach ($accounts->groupBy(fn (HostingAccount $account) => (string) ($account->server_id ?? '')) as $groupAccounts) {
            $client = $groupAccounts->first()->server_id ? FreeNetlyClient::forAccount($groupAccounts->first()) : $freenetly;

            if (! $client->configured()) {
                continue;
            }

            try {
                $usage = $client->diskUsage(
                    $groupAccounts->pluck('username')->filter()->unique()->values()->all()
                );
                self::applyUsage($groupAccounts, $usage, $client);
            } catch (IntegrationException) {
                // Keep the last saved disk values when the panel cannot be reached.
            }
        }

        foreach ($accounts as $account) {
            $percent = $account->diskPercent();

            if ($percent === null) {
                continue;
            }

            $result['checked']++;

            if ($percent >= self::WARN) {
                $result['near_limit']++;
            }

            $level = (int) $account->usage_alert_level;

            if ($percent >= self::HIGH && $level < self::HIGH) {
                self::notify($account, self::HIGH, $percent);
                $result['alerts']++;
            } elseif ($percent >= self::WARN && $level < self::WARN) {
                self::notify($account, self::WARN, $percent);
                $result['alerts']++;
            } elseif ($percent < self::WARN && $level !== 0) {
                // Back below the warning line: allow the next alert later.
                $account->forceFill(['usage_alert_level' => 0])->save();
            }
        }

        return $result;
    }

    /**
     * Accounts at or above the warning line, fullest first.
     *
     * @return Collection<int, HostingAccount>
     */
    public static function nearLimit(): Collection
    {
        return HostingAccount::with('user')
            ->where('status', 'active')
            ->get()
            ->filter(fn (HostingAccount $account) => ($account->diskPercent() ?? 0) >= self::WARN)
            ->sortByDesc(fn (HostingAccount $account) => $account->diskPercent())
            ->values();
    }

    /**
     * @param  Collection<int, HostingAccount>  $accounts
     * @param  array<string, array{disk_used: string, disk_limit: string}>  $usage
     */
    private static function applyUsage(Collection $accounts, array $usage, FreeNetlyClient $freenetly): void
    {
        $packageLimits = null;

        foreach ($accounts as $account) {
            $row = null;

            foreach ([$account->remote_id, $account->username, $account->domain] as $key) {
                $key = strtolower(trim((string) $key));

                if ($key !== '' && isset($usage[$key])) {
                    $row = $usage[$key];

                    break;
                }
            }

            if ($row === null) {
                continue;
            }

            $diskUsed = $row['disk_used'] !== '' ? $row['disk_used'] : null;
            $diskLimit = $row['disk_limit'] !== '' ? $row['disk_limit'] : null;

            // The panel can return no limit for an account. Read the package limit.
            if ($diskLimit === null && trim((string) $account->package) !== '') {
                $packageLimits ??= $freenetly->packageDiskLimits();
                $diskLimit = $packageLimits[strtolower(trim((string) $account->package))] ?? null;
            }

            if ($account->disk_used !== $diskUsed || $account->disk_limit !== $diskLimit) {
                $account->forceFill([
                    'disk_used' => $diskUsed,
                    'disk_limit' => $diskLimit,
                    'last_synced_at' => now(),
                ])->save();
            }
        }
    }

    private static function notify(HostingAccount $account, int $level, float $percent): void
    {
        if ($account->user?->email) {
            Notifier::usageAlert($account, $level, $percent);
        }

        $account->forceFill([
            'usage_alert_level' => $level,
            'usage_alerted_at' => now(),
        ])->save();

        Activity::log('hosting.usage_alert', 'Disk usage alert ('.$level.'%) sent for '.$account->domain.'.', [
            'account_id' => $account->id,
            'percent' => $percent,
        ]);
    }
}

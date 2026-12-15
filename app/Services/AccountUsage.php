<?php

namespace App\Services;

use App\Models\FtpAccount;
use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\ManagedDatabase;
use App\Models\ParkedDomain;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Reads the package limits and the current usage of one account.
 */
class AccountUsage
{
    public function __construct(private readonly PanelHelper $helper) {}

    /**
     * @return array<string, array{label: string, used: string, limit: string, percent: int}>
     */
    public function summary(User $user): array
    {
        $package = $user->package;
        $websiteCount = Website::where('user_id', $user->id)->count();
        $addonUsed = max(0, $websiteCount - 1);
        $databaseUsed = ManagedDatabase::where('user_id', $user->id)->count();
        $ftpUsed = FtpAccount::where('user_id', $user->id)->count();
        $parkedUsed = ParkedDomain::where('user_id', $user->id)->count();
        $mailboxUsed = Mailbox::where('user_id', $user->id)->count();
        $aliasUsed = MailAlias::where('user_id', $user->id)->count();
        $diskUsed = $this->diskUsedBytes($user);
        $bandwidthUsed = $this->bandwidthUsedBytes($user);

        return [
            'disk' => $this->row('Disk space', SystemInfo::formatBytes($diskUsed), SystemInfo::formatBytes($this->diskLimitBytes($user)), $diskUsed, $this->diskLimitBytes($user)),
            'bandwidth' => $this->row('Bandwidth per month', SystemInfo::formatBytes($bandwidthUsed), SystemInfo::formatBytes(($package?->bandwidth_mb ?? 0) * 1024 * 1024), $bandwidthUsed, ($package?->bandwidth_mb ?? 0) * 1024 * 1024),
            'ftp' => $this->row('FTP accounts', (string) $ftpUsed, (string) ($package?->ftp_accounts ?? 0), $ftpUsed, (int) ($package?->ftp_accounts ?? 0)),
            'mysql' => $this->row('MySQL databases', (string) $databaseUsed, (string) ($package?->mysql_databases ?? 0), $databaseUsed, (int) ($package?->mysql_databases ?? 0)),
            'addon' => $this->row('Addon domains', (string) $addonUsed, (string) ($package?->addon_domains ?? 0), $addonUsed, (int) ($package?->addon_domains ?? 0)),
            'parked' => $this->row('Parked domains', (string) $parkedUsed, (string) ($package?->parked_domains ?? 0), $parkedUsed, (int) ($package?->parked_domains ?? 0)),
            'mailboxes' => $this->row('Mailboxes', (string) $mailboxUsed, (string) ($package?->mailboxes ?? 0), $mailboxUsed, (int) ($package?->mailboxes ?? 0)),
            'aliases' => $this->row('Mail aliases', (string) $aliasUsed, (string) ($package?->mail_aliases ?? 0), $aliasUsed, (int) ($package?->mail_aliases ?? 0)),
        ];
    }

    /**
     * One scan per site is slow on a big site. The result is kept for a
     * minute. A write in the file manager asks for a fresh value.
     */
    public function diskUsedBytes(User $user, bool $fresh = false): int
    {
        $scan = fn (): int => $this->scanDisk($user);

        return $fresh ? $scan() : Cache::remember('panel.usage.disk.'.$user->id, 60, $scan);
    }

    public function bandwidthUsedBytes(User $user, bool $fresh = false): int
    {
        $scan = fn (): int => $this->scanBandwidth($user);

        return $fresh ? $scan() : Cache::remember('panel.usage.bandwidth.'.$user->id, 60, $scan);
    }

    /**
     * Forget both stored values, for example after a file is removed.
     */
    public static function forget(User $user): void
    {
        Cache::forget('panel.usage.disk.'.$user->id);
        Cache::forget('panel.usage.bandwidth.'.$user->id);
    }

    private function scanDisk(User $user): int
    {
        $total = 0;

        foreach (Website::where('user_id', $user->id)->get() as $website) {
            try {
                $total += (int) $this->helper->run('site:disk-bytes', $website->domain);
            } catch (Throwable) {
                // The helper is not available on every machine.
            }
        }

        return $total;
    }

    private function scanBandwidth(User $user): int
    {
        $total = 0;

        foreach (Website::where('user_id', $user->id)->get() as $website) {
            try {
                $total += (int) $this->helper->run('site:bandwidth', $website->domain);
            } catch (Throwable) {
                // The access log can be missing.
            }
        }

        return $total;
    }

    public function diskLimitBytes(User $user): int
    {
        return ($user->package?->disk_mb ?? 0) * 1024 * 1024;
    }

    /**
     * @return array{label: string, used: string, limit: string, percent: int}
     */
    private function row(string $label, string $used, string $limit, int|float $usedValue, int|float $limitValue): array
    {
        $percent = $limitValue > 0 ? (int) min(100, round($usedValue / $limitValue * 100)) : 0;

        return [
            'label' => $label,
            'used' => $used,
            'limit' => $limit,
            'percent' => $percent,
        ];
    }
}

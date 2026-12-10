<?php

namespace App\Console\Commands;

use App\Models\HostTask;
use App\Models\MailMigration;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteBackup;
use App\Services\AccountLimits;
use App\Services\BackupScheduler;
use App\Services\PanelEvents;
use App\Services\ScheduleAlerts;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * One alert for everything that needs an administrator: a failed host task, a
 * task that waits too long, a failed mail copy, a failed scheduled step, a
 * backup that is overdue and an account that is at a hard limit.
 */
class WatchScheduled extends Command
{
    protected $signature = 'panel:watch';

    protected $description = 'Make one alert when a scheduled step, a backup or a host task needs attention';

    public function handle(
        ScheduleAlerts $alerts,
        AccountLimits $limits,
        BackupScheduler $backups,
        PanelEvents $events,
    ): int {
        $since = now()->subHours(2);
        $lines = [];

        foreach (HostTask::query()->where('status', 'failed')->where('updated_at', '>=', $since)->latest('updated_at')->limit(10)->get() as $task) {
            $lines[] = 'Host task #'.$task->id.' '.$task->label.' - '.Str::limit((string) $task->output, 160);
        }

        $staleHours = (int) config('panel.host.stale_hours', 1);

        foreach (HostTask::query()->where('status', 'pending')->where('created_at', '<=', now()->subHours($staleHours))->orderBy('id')->limit(5)->get() as $task) {
            $waited = $task->created_at?->diffForHumans() ?? 'some time ago';
            $lines[] = 'Host task #'.$task->id.' has waited since '.$waited.': '.$task->label;
        }

        foreach (MailMigration::query()->where('status', 'failed')->where('updated_at', '>=', $since)->latest('updated_at')->limit(5)->get() as $migration) {
            $lines[] = 'Mail copy #'.$migration->id.' '.$migration->source_user.' - '.Str::limit((string) $migration->log, 160);
        }

        foreach ($events->failed($since) as $event) {
            $lines[] = 'Scheduled step '.$event->kind.' failed: '.Str::limit((string) $event->message, 160);
        }

        foreach (Website::query()->whereIn('backup_frequency', ['daily', 'weekly'])->orderBy('id')->limit(100)->get() as $site) {
            if (! $backups->isDue($site)) {
                continue;
            }

            $last = WebsiteBackup::query()->where('website_id', $site->id)->latest('id')->first();

            if ($last !== null && $last->created_at !== null && $last->created_at->gt(now()->subHours(26))) {
                continue;
            }

            $lines[] = 'A backup of '.$site->domain.' is due and the newest one is '.($last?->created_at?->diffForHumans() ?? 'missing').'.';
        }

        $full = [];

        foreach (User::query()->where('role', '!=', 'admin')->whereNull('suspended_at')->limit(200)->get() as $account) {
            foreach ($limits->summary($account) as $key => $row) {
                if ($row['state'] !== 'full') {
                    continue;
                }

                $full[] = $account->email.' is at its '.str_replace('_', ' ', $key).' limit ('.$row['used'].' of '.$row['limit'].').';
            }
        }

        $lines = array_merge($lines, array_slice($full, 0, 5));

        $sent = $alerts->raise('scheduled-failure', $lines);

        $this->info($lines === []
            ? 'Every scheduled step is in order.'
            : count($lines).' finding(s); '.$sent.' administrator(s) were told.');

        return self::SUCCESS;
    }
}

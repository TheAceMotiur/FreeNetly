<?php

namespace App\Services;

use App\Models\AntivirusScan;
use App\Models\HostTask;
use App\Models\MailAccount;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Collection;

/**
 * ClamAV scan of one site folder or one mailbox. The scan itself is a host
 * task; the panel only stores the result it is told about.
 */
class Antivirus
{
    public function __construct(
        private readonly HostTaskService $tasks,
        private readonly MailOps $mail,
        private readonly WebsiteFileService $files,
    ) {}

    /**
     * @return array{scan: AntivirusScan, task: HostTask}
     */
    public function scanSite(Website $website, User $actor): array
    {
        $report = storage_path('app/private/antivirus/'.$website->id.'-site.log');

        $scan = AntivirusScan::query()->create([
            'website_id' => $website->id,
            'kind' => 'site',
            'status' => 'queued',
            'created_at' => now(),
        ]);

        $task = $this->tasks->queue($actor, 'security', 'Virus scan of '.$website->domain, [
            'clamscan -r --infected --log='.escapeshellarg($report).' '.escapeshellarg(rtrim($this->files->root($website), '/')),
        ], $website);

        return ['scan' => $scan, 'task' => $task];
    }

    /**
     * @return array{scan: AntivirusScan, task: HostTask}
     */
    public function scanMailbox(MailAccount $account, User $actor): array
    {
        $report = storage_path('app/private/antivirus/'.$account->id.'-mail.log');

        $scan = AntivirusScan::query()->create([
            'mail_account_id' => $account->id,
            'kind' => 'mail',
            'status' => 'queued',
            'created_at' => now(),
        ]);

        $task = $this->tasks->queue($actor, 'security', 'Virus scan of '.$account->email, [
            'clamdscan -r --infected --log='.escapeshellarg($report).' '.escapeshellarg($this->mail->mailboxPath($account)),
        ]);

        return ['scan' => $scan, 'task' => $task];
    }

    /**
     * Read the summary of a clamscan log.
     */
    public function record(AntivirusScan $scan, string $output): AntivirusScan
    {
        $infected = 0;

        if (preg_match('/Infected files:\s*(\d+)/i', $output, $match) === 1) {
            $infected = (int) $match[1];
        } else {
            $infected = preg_match_all('/\bFOUND\b/', $output);
        }

        $scan->forceFill([
            'status' => 'done',
            'infected' => $infected,
            'report' => substr($output, 0, 20000),
            'scanned_at' => now(),
        ])->save();

        $owner = $scan->website?->user ?? $scan->mailAccount?->user;

        if ($infected > 0 && $owner instanceof User) {
            $target = $scan->website?->domain ?? $scan->mailAccount?->email;
            app(Monitor::class)->notify(
                $owner,
                'antivirus',
                'A virus scan of '.$target.' found '.$infected.' infected file(s).',
                'critical',
                $scan->website,
            );
        }

        return $scan;
    }

    /**
     * @return Collection<int, AntivirusScan>
     */
    public function recent(User $actor, int $limit = 20): Collection
    {
        $websiteIds = Website::query()->visibleTo($actor)->pluck('id')->all();
        $mailIds = MailAccount::query()->visibleTo($actor)->pluck('id')->all();

        return AntivirusScan::query()
            ->where(fn ($query) => $query->whereIn('website_id', $websiteIds)->orWhereIn('mail_account_id', $mailIds))
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function payload(User $actor): array
    {
        return $this->recent($actor)->map(fn (AntivirusScan $scan): array => [
            'id' => $scan->id,
            'kind' => $scan->kind,
            'target' => $scan->website?->domain ?? $scan->mailAccount?->email,
            'status' => $scan->status,
            'infected' => $scan->infected,
            'at' => $scan->scanned_at?->diffForHumans(),
        ])->values()->all();
    }
}

<?php

namespace App\Services;

use App\Models\CronJob;
use App\Models\CronRun;
use App\Models\HostTask;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Cron jobs are stored per account and turned into one crontab file.
 * A root host installs the file with crontab(1) through a host task.
 */
class CronJobService
{
    public function __construct(
        private readonly HostTaskService $tasks,
        private readonly PanelMailer $mail,
    ) {}

    public function validSchedule(string $schedule): bool
    {
        $fields = preg_split('/\s+/', trim($schedule)) ?: [];

        if (count($fields) !== 5) {
            return false;
        }

        $ranges = [[0, 59], [0, 23], [1, 31], [1, 12], [0, 7]];

        foreach ($fields as $index => $field) {
            if (! $this->validField($field, $ranges[$index][0], $ranges[$index][1])) {
                return false;
            }
        }

        return true;
    }

    public function crontab(User $owner): string
    {
        $jobs = CronJob::query()
            ->where('user_id', $owner->id)
            ->where('enabled', true)
            ->orderBy('id')
            ->get();

        $lines = ['# crontab for '.$owner->username.' - written by FreeNetly', 'MAILTO=""'];

        foreach ($jobs as $job) {
            $lines[] = $this->runLine($job, $owner).' # '.$job->label;
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * One crontab line. It runs the job and writes the exit code with the
     * start time to the result file of the account, so panel:cron-collect can
     * store the run without a daemon on the host.
     */
    public function runLine(CronJob $job, User $owner): string
    {
        $command = str_replace("'", "'\\''", $job->command);

        return $job->schedule.' /bin/sh -c \'code=0; { '.$command.' ; } >>'.$this->outputPath($owner, (int) $job->id)
            .' 2>&1 || code=$?; echo "'.$job->id.' $(date +%s) $code" >>'.$this->resultsPath($owner).'\'';
    }

    public function resultsDirectory(User $owner): string
    {
        return rtrim((string) config('panel.cron.home', '/home'), '/').'/'.$owner->username
            .'/'.trim((string) config('panel.cron.results', '.panel-cron'), '/');
    }

    public function resultsPath(User $owner): string
    {
        return $this->resultsDirectory($owner).'/results';
    }

    public function outputPath(User $owner, int $jobId): string
    {
        return $this->resultsDirectory($owner).'/'.$jobId.'.out';
    }

    /**
     * Read the lines the host wrote for this account and store one run per
     * line. A line that names no job of this account is skipped.
     *
     * @return array{lines: int, recorded: int, skipped: int}
     */
    public function collect(User $owner, int $limit = 500): array
    {
        $path = $this->resultsPath($owner);

        if (! is_file($path)) {
            return ['lines' => 0, 'recorded' => 0, 'skipped' => 0];
        }

        $lines = array_values(array_filter(
            file($path, FILE_IGNORE_NEW_LINES) ?: [],
            static fn (string $line): bool => trim($line) !== '',
        ));
        $recorded = 0;
        $skipped = 0;

        foreach (array_slice($lines, 0, $limit) as $line) {
            $parts = preg_split('/\s+/', trim($line)) ?: [];

            if (count($parts) !== 3 || ! ctype_digit($parts[0]) || ! ctype_digit($parts[1]) || ! ctype_digit($parts[2])) {
                $skipped++;

                continue;
            }

            $job = CronJob::query()
                ->whereKey((int) $parts[0])
                ->where('user_id', $owner->id)
                ->first();

            if (! $job instanceof CronJob) {
                $skipped++;

                continue;
            }

            $started = CarbonImmutable::createFromTimestamp((int) $parts[1]);

            $this->record($job, (int) $parts[2], $this->output($owner, (int) $job->id), $started);
            $job->forceFill(['last_run_at' => $started])->save();

            $recorded++;
        }

        $left = array_slice($lines, $limit);
        file_put_contents($path, $left === [] ? '' : implode("\n", $left)."\n");

        return ['lines' => count($lines), 'recorded' => $recorded, 'skipped' => $skipped];
    }

    /**
     * The last output of one job. The file is removed after it is read, so it
     * cannot grow without a limit.
     */
    private function output(User $owner, int $jobId): ?string
    {
        $path = $this->outputPath($owner, $jobId);

        if (! is_file($path)) {
            return null;
        }

        $text = (string) file_get_contents($path);
        @unlink($path);

        return $text === '' ? null : mb_substr($text, -4000);
    }

    public function apply(User $owner): HostTask
    {
        $directory = storage_path('app/private/cron');

        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        $path = $directory.'/'.$owner->username.'.cron';
        file_put_contents($path, $this->crontab($owner));

        $username = escapeshellarg((string) $owner->username);

        return $this->tasks->queue(
            $owner,
            'cron',
            'Install the crontab for '.$owner->username,
            'install -d -m 700 -o '.$username.' -g '.$username.' '.escapeshellarg($this->resultsDirectory($owner))
                .' && crontab -u '.$username.' '.escapeshellarg($path),
        );
    }

    /**
     * Store one run. A non-zero exit code mails the owner once per run.
     */
    public function record(CronJob $job, ?int $exitCode, ?string $output = null, ?CarbonInterface $startedAt = null): CronRun
    {
        $run = CronRun::query()->create([
            'cron_job_id' => $job->id,
            'started_at' => $startedAt ?? now(),
            'finished_at' => now(),
            'exit_code' => $exitCode,
            'output' => $output === null ? null : mb_substr($output, 0, 8000),
            'created_at' => now(),
        ]);

        if ($exitCode !== null && $exitCode !== 0 && $job->user !== null) {
            $this->mail->send(
                $job->user,
                'Cron job failed: '.$job->label,
                'The job exited with code '.$exitCode.'. Last output: '.mb_substr((string) $output, 0, 500),
            );
        }

        return $run;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function history(CronJob $job, int $limit = 20): array
    {
        return CronRun::query()
            ->where('cron_job_id', $job->id)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (CronRun $run): array => [
                'id' => $run->id,
                'exitCode' => $run->exit_code,
                'failed' => $run->failed(),
                'at' => $run->started_at?->diffForHumans(),
                'output' => $run->output,
            ])->values()->all();
    }

    private function validField(string $field, int $minimum, int $maximum): bool
    {
        if ($field === '*') {
            return true;
        }

        foreach (explode(',', $field) as $part) {
            if (preg_match('/^(\*|\d+)(?:-(\d+))?(?:\/(\d+))?$/', $part, $matches) !== 1) {
                return false;
            }

            if ($matches[1] !== '*') {
                $start = (int) $matches[1];

                if ($start < $minimum || $start > $maximum) {
                    return false;
                }
            }

            if (isset($matches[2]) && $matches[2] !== '') {
                $end = (int) $matches[2];

                if ($end < $minimum || $end > $maximum) {
                    return false;
                }
            }

            if (isset($matches[3]) && $matches[3] !== '' && (int) $matches[3] < 1) {
                return false;
            }
        }

        return true;
    }
}

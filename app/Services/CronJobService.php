<?php

namespace App\Services;

use App\Models\CronJob;
use App\Models\HostTask;
use App\Models\User;

/**
 * Cron jobs are stored per account and turned into one crontab file.
 * A root host installs the file with crontab(1) through a host task.
 */
class CronJobService
{
    public function __construct(private readonly HostTaskService $tasks) {}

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
            $lines[] = $job->crontabLine().' # '.$job->label;
        }

        return implode("\n", $lines)."\n";
    }

    public function apply(User $owner): HostTask
    {
        $directory = storage_path('app/private/cron');

        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        $path = $directory.'/'.$owner->username.'.cron';
        file_put_contents($path, $this->crontab($owner));

        return $this->tasks->queue(
            $owner,
            'cron',
            'Install the crontab for '.$owner->username,
            'crontab -u '.escapeshellarg($owner->username).' '.escapeshellarg($path),
        );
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

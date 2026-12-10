<?php

namespace App\Services;

use App\Models\UsageSnapshot;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Reads the combined access log per site and stores one row per website per
 * day. When the log is not on this machine the row is skipped, not faked.
 */
class UsageCollector
{
    public function __construct(private readonly WebsiteFileService $files) {}

    /**
     * Parse one combined log line: IP - - [date] "GET / HTTP/1.1" 200 1234.
     *
     * @return array{bytes: int, status: int}|null
     */
    public function parseLine(string $line): ?array
    {
        if (preg_match('/"\s+(\d{3})\s+(\d+|-)(?:\s|$)/', $line, $matches) !== 1) {
            return null;
        }

        return [
            'status' => (int) $matches[1],
            'bytes' => $matches[2] === '-' ? 0 : (int) $matches[2],
        ];
    }

    /**
     * @return array<string, array{visits: int, bytes: int}>
     */
    public function totalsFromLog(string $path): array
    {
        $totals = ['visits' => 0, 'bytes' => 0];

        if (! is_file($path) || ! is_readable($path)) {
            return $totals;
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return $totals;
        }

        while (($line = fgets($handle)) !== false) {
            $entry = $this->parseLine($line);

            if ($entry === null) {
                continue;
            }

            $totals['visits']++;
            $totals['bytes'] += $entry['bytes'];
        }

        fclose($handle);

        return $totals;
    }

    /**
     * @return int rows written
     */
    public function collect(?Carbon $day = null): int
    {
        $day = ($day ?? Carbon::today())->startOfDay();
        $directory = (string) config('panel.usage.access_logs', '/var/log/apache2');
        $written = 0;

        foreach (Website::query()->with('user')->get() as $website) {
            if (! $website->user instanceof User) {
                continue;
            }

            $totals = ['visits' => 0, 'bytes' => 0];

            foreach ([$website->domain.'.access.log', $website->domain.'.log'] as $candidate) {
                $path = rtrim($directory, '/').'/'.$candidate;

                if (is_file($path)) {
                    $totals = $this->totalsFromLog($path);

                    break;
                }
            }

            $megabytes = (int) ceil($totals['bytes'] / 1024 / 1024);
            $previous = UsageSnapshot::query()
                ->where('website_id', $website->id)
                ->where('captured_on', '<', $day->toDateString())
                ->orderByDesc('captured_on')
                ->first();

            $previousCumulative = $previous?->cumulative_mb ?? 0;
            $rotated = $megabytes < $previousCumulative;

            UsageSnapshot::query()->updateOrCreate(
                [
                    'user_id' => $website->user_id,
                    'website_id' => $website->id,
                    'captured_on' => $day->toDateString(),
                ],
                [
                    'visits' => $totals['visits'],
                    'bandwidth_mb' => $rotated ? $megabytes : max(0, $megabytes - $previousCumulative),
                    'cumulative_mb' => $megabytes,
                    'disk_mb' => $this->safeSize($website),
                ],
            );

            $written++;
        }

        return $written;
    }

    /**
     * @return array<int, array{captured_on: string, visits: int, bandwidth_mb: int}>
     */
    public function history(User $user, int $days = 14): array
    {
        return UsageSnapshot::query()
            ->where('user_id', $user->id)
            ->where('captured_on', '>=', now()->subDays($days)->toDateString())
            ->orderBy('captured_on')
            ->get()
            ->groupBy(fn (UsageSnapshot $row): string => $row->captured_on->toDateString())
            ->map(fn ($rows, string $date): array => [
                'captured_on' => $date,
                'visits' => (int) $rows->sum('visits'),
                'bandwidth_mb' => (int) $rows->sum('bandwidth_mb'),
            ])
            ->values()
            ->all();
    }

    private function safeSize(Website $website): int
    {
        try {
            return $this->files->sizeMb($website);
        } catch (Throwable) {
            return 0;
        }
    }
}

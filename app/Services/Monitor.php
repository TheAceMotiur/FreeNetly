<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\ResourceSample;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Collection;

/**
 * One sample per site, then an alert when the account disk passes 90% or a
 * certificate or backup needs attention. Alerts are plain rows the panel shows.
 */
class Monitor
{
    public function __construct(
        private readonly WebsiteFileService $files,
        private readonly AccountLimits $limits,
    ) {}

    public function sample(Website $website): ResourceSample
    {
        $disk = $this->files->sizeMb($website);
        $load = $this->loadPerCore();

        $sample = ResourceSample::query()->create([
            'website_id' => $website->id,
            'cpu_percent' => $load,
            'memory_mb' => 0,
            'disk_mb' => $disk,
            'io_kb' => 0,
            'sampled_at' => now(),
        ]);

        $this->checkDisk($website, $disk);

        return $sample;
    }

    /**
     * @return array{sites: int, alerts: int}
     */
    public function capture(): array
    {
        $alerts = 0;

        Website::query()->chunkById(50, function (Collection $sites) use (&$alerts): void {
            foreach ($sites as $site) {
                $this->sample($site);
                $alerts++;
            }
        });

        ResourceSample::query()->where('sampled_at', '<', now()->subDays(7))->delete();

        return ['sites' => $alerts, 'alerts' => Alert::query()->whereNull('read_at')->count()];
    }

    /**
     * Points for a small chart, newest last.
     *
     * @return array<int, array<string, mixed>>
     */
    public function series(Website $website, int $days = 7): array
    {
        $days = max(1, min(90, $days));

        return ResourceSample::query()
            ->where('website_id', $website->id)
            ->where('sampled_at', '>=', now()->subDays($days))
            ->orderBy('sampled_at')
            ->limit(500)
            ->get()
            ->map(fn (ResourceSample $sample): array => [
                'at' => $sample->sampled_at?->toIso8601String(),
                'cpu' => (float) $sample->cpu_percent,
                'memory' => (int) $sample->memory_mb,
                'disk' => (int) $sample->disk_mb,
            ])->values()->all();
    }

    /**
     * The busiest sites of an account, so a reseller can see one page.
     *
     * @return array<int, array<string, mixed>>
     */
    public function topSites(User $user, int $limit = 10): array
    {
        return Website::query()
            ->visibleTo($user)
            ->withCount(['resourceSamples as samples_count'])
            ->orderByDesc('samples_count')
            ->limit($limit)
            ->get()
            ->map(function (Website $site): array {
                $sample = ResourceSample::query()->where('website_id', $site->id)->latest('sampled_at')->first();

                return [
                    'id' => $site->id,
                    'domain' => $site->domain,
                    'cpu' => (float) ($sample?->cpu_percent ?? 0),
                    'memoryMb' => (int) ($sample?->memory_mb ?? 0),
                    'diskMb' => (int) ($sample?->disk_mb ?? 0),
                ];
            })->values()->all();
    }

    public function checkDisk(Website $website, int $usedMb): ?Alert
    {
        $user = $website->user;

        if ($user === null) {
            return null;
        }

        $limit = $this->limits->limit($user, 'disk_mb');

        if ($limit <= 0 || $usedMb < (int) ceil($limit * 0.9)) {
            return null;
        }

        return $this->notify(
            $user,
            'disk',
            'Disk use for '.$website->domain.' is '.$usedMb.' MB of '.$limit.' MB.',
            'warning',
            $website,
        );
    }

    /**
     * @return Collection<int, Alert>
     */
    public function alerts(User $user, bool $unreadOnly = false): Collection
    {
        return Alert::query()
            ->where('user_id', $user->id)
            ->when($unreadOnly, fn ($query) => $query->whereNull('read_at'))
            ->orderByDesc('id')
            ->limit(50)
            ->get();
    }

    public function unreadCount(User $user): int
    {
        return Alert::query()->where('user_id', $user->id)->whereNull('read_at')->count();
    }

    public function markRead(User $user, ?int $id = null): int
    {
        return Alert::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->when($id !== null, fn ($query) => $query->whereKey($id))
            ->update(['read_at' => now()]);
    }

    public function notify(User $user, string $kind, string $message, string $level = 'info', ?Website $website = null): Alert
    {
        $exists = Alert::query()
            ->where('user_id', $user->id)
            ->where('kind', $kind)
            ->where('level', $level)
            ->when($website !== null, fn ($query) => $query->where('website_id', $website->id))
            ->whereDate('created_at', now()->toDateString())
            ->exists();

        if ($exists) {
            return Alert::query()
                ->where('user_id', $user->id)
                ->where('kind', $kind)
                ->latest('id')
                ->firstOrFail();
        }

        return Alert::query()->create([
            'user_id' => $user->id,
            'website_id' => $website?->id,
            'kind' => $kind,
            'level' => $level,
            'message' => $message,
        ]);
    }

    private function loadPerCore(): float
    {
        if (! function_exists('sys_getloadavg')) {
            return 0.0;
        }

        $load = sys_getloadavg();

        if ($load === false) {
            return 0.0;
        }

        return round(min(100, $load[0] * 100 / max(1, $this->cores())), 2);
    }

    private function cores(): int
    {
        if (is_file('/proc/cpuinfo')) {
            $count = substr_count((string) file_get_contents('/proc/cpuinfo'), 'processor');

            return max(1, $count);
        }

        return 1;
    }
}

<?php

namespace App\Services;

use App\Models\User;
use App\Models\Website;
use App\Models\WordPressAudit;
use Illuminate\Database\Eloquent\Collection;

/**
 * One row per site with the core version and the plugins that need an update.
 * The read is a host task that runs wp-cli; the panel stores the answer.
 */
class WordPressInventory
{
    public function __construct(
        private readonly HostTaskService $tasks,
        private readonly WebsiteFileService $files,
    ) {}

    public function queue(Website $website, ?User $actor = null): WordPressAudit
    {
        $audit = WordPressAudit::query()->create([
            'website_id' => $website->id,
            'status' => 'queued',
            'created_at' => now(),
        ]);

        $root = escapeshellarg(rtrim($this->files->root($website), '/'));
        $json = escapeshellarg(storage_path('app/private/wp-audit/'.$website->id.'.json'));

        $this->tasks->queue($actor, 'wordpress', 'Read WordPress versions of '.$website->domain, [
            'mkdir -p '.escapeshellarg(dirname(storage_path('app/private/wp-audit/'.$website->id.'.json'))),
            'wp core version --path='.$root.' --allow-root > '.$json,
            'wp plugin list --path='.$root.' --format=json --allow-root >> '.$json,
        ], $website);

        return $audit;
    }

    /**
     * @param  array{core_version?: string|null, plugins?: array<int, array<string, mixed>>, themes?: array<int, array<string, mixed>>}  $data
     */
    public function record(Website $website, array $data, ?WordPressAudit $audit = null): WordPressAudit
    {
        $plugins = $this->rows($data['plugins'] ?? []);
        $themes = $this->rows($data['themes'] ?? []);
        $core = isset($data['core_version']) ? (string) $data['core_version'] : null;
        $issues = [];

        foreach ($plugins as $plugin) {
            if (($plugin['update'] ?? 'none') !== 'none') {
                $issues[] = 'Plugin '.$plugin['name'].' has an update'.($plugin['version'] ? ' from '.$plugin['version'] : '').'.';
            }
        }

        if (($data['core_update'] ?? false) === true) {
            $issues[] = 'WordPress core has an update.';
        }

        if ($audit !== null && (int) $audit->website_id === (int) $website->id) {
            $audit->forceFill([
                'core_version' => $core,
                'plugins' => $plugins,
                'themes' => $themes,
                'issues' => $issues,
                'status' => 'done',
                'checked_at' => now(),
            ])->save();

            return $audit;
        }

        return WordPressAudit::query()->create([
            'website_id' => $website->id,
            'core_version' => $core,
            'plugins' => $plugins,
            'themes' => $themes,
            'issues' => $issues,
            'status' => 'done',
            'checked_at' => now(),
            'created_at' => now(),
        ]);
    }

    /**
     * Queue a read for every site that has a WordPress install in the panel.
     *
     * @return array{queued: int}
     */
    public function auditAll(): array
    {
        $queued = 0;

        Website::query()
            ->whereHas('appInstalls', fn ($query) => $query->where('app', 'wordpress'))
            ->chunkById(50, function (Collection $sites) use (&$queued): void {
                foreach ($sites as $site) {
                    $this->queue($site);
                    $queued++;
                }
            });

        return ['queued' => $queued];
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(User $actor): array
    {
        $sites = Website::query()->visibleTo($actor)->pluck('id')->all();

        $latest = WordPressAudit::query()
            ->whereIn('website_id', $sites)
            ->orderByDesc('id')
            ->get()
            ->unique('website_id');

        $outdated = $latest->filter(fn (WordPressAudit $audit): bool => ($audit->issues ?? []) !== []);

        return [
            'sites' => $latest->count(),
            'outdated' => $outdated->count(),
            'plugins' => $latest->sum(fn (WordPressAudit $audit): int => count($audit->plugins ?? [])),
            'rows' => $latest->map(fn (WordPressAudit $audit): array => [
                'id' => $audit->website_id,
                'website' => $audit->website?->domain,
                'status' => $audit->status,
                'core' => $audit->core_version,
                'plugins' => count($audit->plugins ?? []),
                'issues' => $audit->issues ?? [],
                'checked' => $audit->checked_at?->diffForHumans(),
            ])->values()->all(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function rows(array $rows): array
    {
        return array_map(static fn (array $row): array => [
            'name' => (string) ($row['name'] ?? ''),
            'status' => (string) ($row['status'] ?? 'unknown'),
            'version' => (string) ($row['version'] ?? ''),
            'update' => (string) ($row['update'] ?? 'none'),
            'update_version' => (string) ($row['update_version'] ?? ''),
        ], array_filter($rows, 'is_array'));
    }
}

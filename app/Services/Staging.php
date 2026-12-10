<?php

namespace App\Services;

use App\Models\DatabaseInstance;
use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A staging copy of a site: files and the database. Push copies both back to
 * the live site and takes a backup first.
 */
class Staging
{
    public function __construct(
        private readonly WebsiteFileService $files,
        private readonly WebsiteBackupService $backups,
        private readonly HostTaskService $tasks,
    ) {}

    public function create(Website $live, User $actor): Website
    {
        if ($live->isStaging()) {
            throw ValidationException::withMessages(['site' => 'A staging site cannot have its own staging site.']);
        }

        $domain = 'staging.'.$live->domain;

        if (Website::query()->where('domain', $domain)->exists()) {
            $domain = 'staging-'.Str::lower(Str::random(4)).'.'.$live->domain;
        }

        $staging = Website::query()->create([
            'user_id' => $live->user_id,
            'domain' => $domain,
            'engine' => $live->engine,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'php_version' => $live->php_version,
            'port' => 80,
            'ssl_enabled' => false,
            'force_https' => false,
            'gzip_enabled' => true,
            'autossl' => false,
            'status' => $live->status,
            'owner' => $live->owner,
            'staging_of' => $live->id,
        ]);

        $copied = $this->files->copyTo($live, $staging);
        $database = $this->copyDatabase($live, $staging);

        $commands = [
            'rsync -a --delete '.escapeshellarg($this->files->root($live)).'/ '.escapeshellarg($this->files->root($staging)).'/',
        ];

        if ($database !== null) {
            $commands[] = $database;
        }

        $this->tasks->queue($actor, 'staging', 'Sync staging files for '.$domain, $commands, $staging);

        $staging->forceFill([
            'notes' => $copied.' file(s) copied from '.$live->domain.'.'.($database === null ? ' No database was linked.' : ' The database was copied.'),
        ])->save();

        return $staging;
    }

    public function push(Website $staging, User $actor, bool $includeDatabase = true): HostTask
    {
        $live = $staging->stagingParent;

        if ($live === null) {
            throw ValidationException::withMessages(['site' => 'This site is not a staging copy.']);
        }

        $this->backups->create($live, $actor);
        $copied = $this->files->copyTo($staging, $live);
        $database = $includeDatabase ? $this->syncDatabase($staging, $live) : null;

        $commands = [
            'rsync -a --delete '.escapeshellarg($this->files->root($staging)).'/ '.escapeshellarg($this->files->root($live)).'/',
            'echo '.escapeshellarg($copied.' file(s) pushed.'),
        ];

        if ($database !== null) {
            $commands[] = $database;
        }

        return $this->tasks->queue($actor, 'staging', 'Push staging files to '.$live->domain, $commands, $live);
    }

    /**
     * What a push would change. Nothing is copied and no task is queued.
     *
     * @return array<int, string>
     */
    public function previewPush(Website $staging, bool $includeDatabase = true): array
    {
        $live = $staging->stagingParent;

        if ($live === null) {
            throw ValidationException::withMessages(['site' => 'This site is not a staging copy.']);
        }

        $source = $this->files->root($staging);
        $target = $this->files->root($live);
        $stagingFiles = $this->relativeFiles($source);
        $liveFiles = $this->relativeFiles($target);
        $changed = [];
        $new = 0;

        foreach ($stagingFiles as $relative => $size) {
            $path = $target.'/'.$relative;

            if (! is_file($path)) {
                $new++;

                continue;
            }

            if ((int) filesize($path) !== $size && count($changed) < 25) {
                $changed[] = $relative;
            }
        }

        $missing = count(array_diff(array_keys($liveFiles), array_keys($stagingFiles)));

        $lines = [
            count($stagingFiles).' file(s) would go from '.$staging->domain.' to '.$live->domain.'.',
            $new.' file(s) are new; '.$missing.' file(s) of the live site are not in the staging copy and --delete would remove them.',
        ];

        foreach ($changed as $relative) {
            $lines[] = 'changed: '.$relative;
        }

        $database = $this->databaseFor($staging);

        if (! $includeDatabase) {
            $lines[] = 'The database would stay as it is.';
        } elseif ($database instanceof DatabaseInstance) {
            $lines[] = 'The database '.$database->name.' would be overwritten by the one of the staging site.';
        } else {
            $lines[] = 'No database is linked to the staging site.';
        }

        $lines[] = 'A backup of the live site is taken first.';
        $lines[] = 'A check copies nothing. Push to write it.';

        return $lines;
    }

    public function destroy(Website $staging): void
    {
        $database = $this->databaseFor($staging);

        if ($database instanceof DatabaseInstance && str_starts_with($database->name, 'stg_')) {
            $database->delete();
        }

        $staging->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Website $website): array
    {
        $database = $this->databaseFor($website);

        return [
            'isStaging' => $website->isStaging(),
            'liveDomain' => $website->stagingParent?->domain,
            'database' => $database?->name,
            'staging' => Website::query()
                ->where('staging_of', $website->id)
                ->orderBy('domain')
                ->get()
                ->map(fn (Website $site): array => ['id' => $site->id, 'domain' => $site->domain])
                ->values(),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function relativeFiles(string $root): array
    {
        if (! is_dir($root)) {
            return [];
        }

        $files = [];
        $base = rtrim(str_replace('\\', '/', $root), '/');
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY,
        );

        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $relative = ltrim(str_replace($base, '', str_replace('\\', '/', $file->getPathname())), '/');
            $files[$relative] = (int) $file->getSize();
        }

        return $files;
    }

    private function copyDatabase(Website $live, Website $staging): ?string
    {
        $source = $this->databaseFor($live);

        if (! $source instanceof DatabaseInstance) {
            return null;
        }

        $name = Str::limit('stg_'.$source->name, 60, '');

        if (DatabaseInstance::query()->where('name', $name)->exists()) {
            $name = Str::limit('stg_'.Str::lower(Str::random(4)).'_'.$source->name, 60, '');
        }

        $target = DatabaseInstance::query()->create([
            'user_id' => $live->user_id,
            'name' => $name,
            'engine' => $source->engine,
            'username' => Str::limit($name, 24, ''),
            'password' => Str::password(20, symbols: true),
            'charset' => $source->charset,
            'status' => $source->status,
        ]);

        $staging->forceFill(['env' => array_merge($staging->env ?? [], ['DB_DATABASE' => $target->name])])->save();

        return $this->copyCommand($source, $target);
    }

    private function syncDatabase(Website $staging, Website $live): ?string
    {
        $source = $this->databaseFor($staging);
        $target = $this->databaseFor($live);

        if (! $source instanceof DatabaseInstance || ! $target instanceof DatabaseInstance) {
            return null;
        }

        return $this->copyCommand($source, $target);
    }

    private function copyCommand(DatabaseInstance $source, DatabaseInstance $target): string
    {
        return 'mysqldump --single-transaction -u '.escapeshellarg($source->username)
            .' -p'.escapeshellarg($source->password).' '.escapeshellarg($source->name)
            .' | mysql -u '.escapeshellarg($target->username).' -p'.escapeshellarg($target->password)
            .' '.escapeshellarg($target->name);
    }

    private function databaseFor(Website $website): ?DatabaseInstance
    {
        $name = $website->env['DB_DATABASE'] ?? null;

        $query = DatabaseInstance::query()->where('user_id', $website->user_id);

        if (filled($name)) {
            $query->where('name', (string) $name);
        } else {
            $query->where('name', 'like', Str::slug(str_replace('.', '_', $website->domain), '_').'%');
        }

        return $query->first();
    }
}

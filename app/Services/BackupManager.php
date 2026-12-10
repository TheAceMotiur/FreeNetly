<?php

namespace App\Services;

use App\Enums\DatabaseEngine;
use App\Enums\ResourceStatus;
use App\Models\BackupTarget;
use App\Models\DatabaseInstance;
use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteBackup;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Backup targets (S3 or rsync), archive checks and restore into a new site.
 * The copy itself is a host task, so a failed copy is visible.
 */
class BackupManager
{
    public function __construct(
        private readonly WebsiteBackupService $backups,
        private readonly WebsiteFileService $files,
        private readonly HostTaskService $tasks,
    ) {}

    /**
     * @param  array<string, string>  $config
     */
    public function saveTarget(?Website $website, User $user, string $kind, array $config): BackupTarget
    {
        if (! in_array($kind, ['s3', 'rsync'], true)) {
            throw ValidationException::withMessages(['kind' => 'Use s3 or rsync.']);
        }

        $required = $kind === 's3' ? ['bucket', 'region'] : ['host', 'path'];

        foreach ($required as $key) {
            if (! filled($config[$key] ?? null)) {
                throw ValidationException::withMessages(['config' => 'The field '.$key.' is required for '.$kind.'.']);
            }
        }

        return BackupTarget::query()->create([
            'user_id' => $user->id,
            'website_id' => $website?->id,
            'kind' => $kind,
            'config' => $config,
            'active' => true,
        ]);
    }

    /**
     * Files and the database in one step. The dump is written next to the zip
     * by a host task; the manifest says which database it holds.
     *
     * @return array{backup: WebsiteBackup, task: HostTask|null}
     */
    public function createWithDatabase(Website $website, User $actor): array
    {
        $backup = $this->backups->create($website, $actor);
        $database = DatabaseInstance::query()->where('user_id', $website->user_id)->orderBy('id')->first();

        if (! $database instanceof DatabaseInstance) {
            return ['backup' => $backup, 'task' => null];
        }

        $dump = $this->backups->path($backup).'.sql';
        $task = $this->tasks->queue($actor, 'backup', 'Database dump for '.$website->domain, [
            'mysqldump --single-transaction -u '.escapeshellarg($database->username)
                .' -p'.escapeshellarg($database->password).' '.escapeshellarg($database->name)
                .' > '.escapeshellarg($dump),
        ], $website);

        $backup->forceFill(['manifest' => [
            'database' => $database->name,
            'dump' => basename($dump),
            'at' => now()->toIso8601String(),
        ]])->save();

        return ['backup' => $backup, 'task' => $task];
    }

    /**
     * @return array{ok: bool, files: int, message: string}
     */
    public function verify(WebsiteBackup $backup): array
    {
        $path = $this->backups->path($backup);

        if (! is_file($path)) {
            return ['ok' => false, 'files' => 0, 'message' => 'The archive file is not on this server.'];
        }

        $zip = new \ZipArchive;

        if ($zip->open($path) !== true) {
            return ['ok' => false, 'files' => 0, 'message' => 'The archive cannot be opened.'];
        }

        $count = $zip->numFiles;
        $zip->close();

        return ['ok' => $count > 0, 'files' => $count, 'message' => $count.' file(s) can be read from the archive.'];
    }

    public function restoreAsNew(WebsiteBackup $backup, User $actor, string $domain): Website
    {
        if (Website::query()->where('domain', $domain)->exists()) {
            throw ValidationException::withMessages(['domain' => 'This domain is already in the panel.']);
        }

        $path = $this->backups->path($backup);

        if (! is_file($path)) {
            throw ValidationException::withMessages(['backup' => 'The archive file is not on this server.']);
        }

        $site = Website::query()->create([
            'user_id' => $actor->id,
            'domain' => $domain,
            'engine' => $backup->website->engine,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'php_version' => $backup->website->php_version,
            'port' => 80,
            'ssl_enabled' => true,
            'force_https' => true,
            'gzip_enabled' => true,
            'autossl' => true,
            'status' => $backup->website->status,
            'owner' => $actor->name,
        ]);

        $zip = new \ZipArchive;
        $target = $this->files->root($site);

        if ($zip->open($path) === true) {
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = (string) $zip->getNameIndex($index);

                if (str_contains($name, '..') || str_starts_with($name, '/')) {
                    continue;
                }

                $file = $target.'/'.$name;

                if (str_ends_with($name, '/')) {
                    File::ensureDirectoryExists($file);

                    continue;
                }

                File::ensureDirectoryExists(dirname($file));
                file_put_contents($file, (string) $zip->getFromIndex($index));
            }

            $zip->close();
        }

        $manifest = $backup->manifest ?? [];

        if (filled($manifest['database'] ?? null)) {
            $dump = $this->backups->path($backup).'.sql';
            $slug = substr(preg_replace('/[^a-z0-9_]/', '_', strtolower($domain)) ?: 'site', 0, 50);

            $database = DatabaseInstance::query()->create([
                'user_id' => $site->user_id,
                'name' => $slug.'_restore',
                'engine' => DatabaseEngine::Mysql,
                'username' => substr($slug, 0, 24),
                'password' => Str::password(20, symbols: true),
                'charset' => 'utf8mb4',
                'status' => ResourceStatus::Active,
            ]);

            if (is_file($dump)) {
                $this->tasks->queue($actor, 'backup', 'Restore the database of '.$domain, [
                    'mysql -u '.escapeshellarg($database->username).' -p'.escapeshellarg($database->password)
                        .' '.escapeshellarg($database->name).' < '.escapeshellarg($dump),
                ], $site);
            }
        }

        return $site;
    }

    /**
     * @return array<int, HostTask>
     */
    public function dispatch(Website $website, WebsiteBackup $backup): array
    {
        $path = $this->backups->path($backup);
        $targets = BackupTarget::query()
            ->where('active', true)
            ->where(fn ($query) => $query->where('website_id', $website->id)->orWhere('user_id', $website->user_id))
            ->get();

        $tasks = [];

        foreach ($targets as $target) {
            $command = $target->kind === 's3'
                ? 'aws s3 cp '.escapeshellarg($path).' '.escapeshellarg('s3://'.($target->config['bucket'] ?? '').'/'.($target->config['path'] ?? $website->domain).'/')
                : 'rsync -az '.escapeshellarg($path).' '.escapeshellarg(($target->config['host'] ?? '').':'.($target->config['path'] ?? '/backups'));

            $tasks[] = $this->tasks->queue($website->user, 'backup', 'Copy backup to '.$target->kind, $command, $website);
        }

        return $tasks;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function payload(User $user): array
    {
        return BackupTarget::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->get()
            ->map(fn (BackupTarget $target): array => [
                'id' => $target->id,
                'kind' => $target->kind,
                'active' => $target->active,
                'summary' => $target->kind === 's3'
                    ? ($target->config['bucket'] ?? '').' / '.($target->config['region'] ?? '')
                    : ($target->config['host'] ?? '').':'.($target->config['path'] ?? ''),
            ])->values()->all();
    }
}

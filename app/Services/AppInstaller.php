<?php

namespace App\Services;

use App\Enums\DatabaseEngine;
use App\Enums\ResourceStatus;
use App\Models\AppInstall;
use App\Models\DatabaseInstance;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * WordPress and the other apps the panel knows. The panel makes the database
 * and the command; wp-cli runs it on the host, so no download happens in a web
 * request and a failure is visible instead of hidden.
 */
class AppInstaller
{
    public function __construct(
        private readonly AccountLimits $limits,
        private readonly HostTaskService $tasks,
        private readonly WebsiteFileService $files,
    ) {}

    public function install(Website $website, User $actor, string $app = 'wordpress'): AppInstall
    {
        $definition = config('panel.apps.'.$app);

        if (! is_array($definition)) {
            throw ValidationException::withMessages(['app' => 'The panel does not know this app.']);
        }

        $needsDatabase = (bool) ($definition['database'] ?? true);

        if ($needsDatabase) {
            $this->limits->ensure($actor, 'databases', 'app', 'This account is at its database limit. Remove a database first.');
        }

        return DB::transaction(function () use ($website, $actor, $app, $definition, $needsDatabase): AppInstall {
            $base = preg_replace('/[^a-z0-9]/', '', strtolower($website->domain)) ?: 'site';
            $suffix = Str::lower(Str::random(6));

            $database = $needsDatabase
                ? DatabaseInstance::query()->create([
                    'user_id' => $actor->id,
                    'name' => substr($base, 0, 20).'_'.substr($suffix, 0, 4),
                    'engine' => DatabaseEngine::Mysql,
                    'username' => substr($base, 0, 12).'_'.$suffix,
                    'password' => Str::password(24, symbols: true),
                    'charset' => 'utf8mb4',
                    'size_mb' => 0,
                    'status' => ResourceStatus::Active,
                ])
                : null;

            $install = AppInstall::query()->create([
                'website_id' => $website->id,
                'database_id' => $database?->id,
                'app' => $app,
                'version' => $definition['version'] ?? null,
                'status' => 'queued',
                'admin_url' => 'https://'.$website->domain.((string) ($definition['admin_url'] ?? '/')),
            ]);

            $this->tasks->queue(
                $actor,
                'app',
                'Install '.$definition['label'].' on '.$website->domain,
                $this->command($website, $database, $definition),
                $website,
            );

            return $install;
        });
    }

    public function remove(AppInstall $install): void
    {
        $install->loadMissing('website', 'database');

        $this->tasks->queue(
            $install->website?->user,
            'app',
            'Remove '.$install->app.' from '.($install->website?->domain ?? 'the website'),
            'rm -rf '.escapeshellarg($this->path($install)->path).'/*',
            $install->website,
        );

        $install->database?->delete();
        $install->delete();
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function command(Website $website, ?DatabaseInstance $database, array $definition): string
    {
        $replacements = [
            '%path%' => $this->path($website)->path,
            '%domain%' => $website->domain,
            '%database%' => $database?->name ?? '',
            '%username%' => $database?->username ?? '',
            '%password%' => $database === null ? '' : (string) $database->password,
        ];

        return str_replace(
            array_keys($replacements),
            array_values($replacements),
            (string) ($definition['command'] ?? ''),
        );
    }

    /**
     * @return object{path: string}
     */
    private function path(AppInstall|Website $subject): object
    {
        $website = $subject instanceof AppInstall ? $subject->website : $subject;

        return (object) ['path' => $this->files->root($website)];
    }
}

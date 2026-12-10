<?php

namespace App\Services;

use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Export one account to a zip that this panel can import again. The zip holds
 * account.json and the website files. It is not a cPanel or DirectAdmin
 * package; those formats need their own importers.
 */
class AccountBundleService
{
    public function __construct(
        private readonly WebsiteFileService $files,
        private readonly AccountLimits $limits,
        private readonly AccountService $accounts,
    ) {}

    public function export(User $account): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages(['export' => 'The zip extension is not enabled on this server.']);
        }

        $directory = storage_path('app/private/exports');

        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        $path = $directory.'/'.$account->username.'-'.now()->format('YmdHis').'.zip';
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw ValidationException::withMessages(['export' => 'The export file could not be created.']);
        }

        $zip->addFromString('account.json', json_encode($this->payload($account), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');

        foreach ($account->websites()->get() as $website) {
            $this->addFolder($zip, $this->files->root($website), 'files/'.$website->domain);
        }

        $zip->close();

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(User $account): array
    {
        $account->loadMissing(['plan', 'websites']);

        return [
            'format' => 'freenetly-account',
            'version' => 1,
            'exported_at' => now()->toIso8601String(),
            'account' => [
                'name' => $account->name,
                'email' => $account->email,
                'username' => $account->username,
                'plan' => $account->plan?->name,
                'limits' => $this->limits->summary($account),
            ],
            'websites' => $account->websites->map(fn (Website $website): array => [
                'domain' => $website->domain,
                'engine' => $website->engine->value,
                'php_version' => $website->php_version,
                'port' => $website->port,
                'ssl_enabled' => $website->ssl_enabled,
                'force_https' => $website->force_https,
                'gzip_enabled' => $website->gzip_enabled,
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{user: User, websites: int, skipped: array<int, string>}
     */
    public function import(User $actor, array $payload): array
    {
        $data = $payload['account'] ?? null;

        if (! is_array($data) || ! isset($data['email'])) {
            throw ValidationException::withMessages(['bundle' => 'This is not a FreeNetly account bundle.']);
        }

        if (User::query()->where('email', strtolower((string) $data['email']))->exists()) {
            throw ValidationException::withMessages(['bundle' => 'An account with this e-mail address already exists.']);
        }

        $limits = [];

        foreach ($data['limits'] ?? [] as $key => $row) {
            $limits[$key] = is_array($row) ? ($row['limit'] ?? null) : $row;
        }

        $user = $this->accounts->create($actor, [
            'name' => $data['name'] ?? $data['email'],
            'email' => $data['email'],
            'username' => $data['username'] ?? null,
            'password' => Str::password(20, symbols: true),
            'plan' => $data['plan'] ?? null,
            'limits' => $limits,
        ]);

        $created = 0;
        $skipped = [];

        foreach ($payload['websites'] ?? [] as $website) {
            $domain = strtolower((string) ($website['domain'] ?? ''));

            if ($domain === '' || Website::query()->where('domain', $domain)->exists()) {
                $skipped[] = $domain;

                continue;
            }

            Website::query()->create([
                'user_id' => $user->id,
                'domain' => $domain,
                'engine' => $website['engine'] ?? 'apache',
                'document_root' => app(AccountHome::class)->documentRoot($user, $domain),
                'php_version' => $website['php_version'] ?? '8.4',
                'port' => (int) ($website['port'] ?? 80),
                'ssl_enabled' => (bool) ($website['ssl_enabled'] ?? true),
                'force_https' => (bool) ($website['force_https'] ?? true),
                'gzip_enabled' => (bool) ($website['gzip_enabled'] ?? true),
                'status' => 'active',
                'owner' => $user->name,
            ]);

            $created++;
        }

        return ['user' => $user, 'websites' => $created, 'skipped' => $skipped];
    }

    private function addFolder(ZipArchive $zip, string $root, string $prefix): void
    {
        if (! is_dir($root)) {
            return;
        }

        $zip->addEmptyDir($prefix);

        foreach (scandir($root) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $path = $root.'/'.$name;

            if (is_dir($path)) {
                $this->addFolder($zip, $path, $prefix.'/'.$name);

                continue;
            }

            if (is_file($path) && filesize($path) < 20 * 1024 * 1024) {
                $zip->addFile($path, $prefix.'/'.$name);
            }
        }
    }

    public function cleanup(string $path): void
    {
        if (is_file($path) && str_starts_with($path, storage_path('app/private/exports'))) {
            unlink($path);
        }
    }

    public function freeSpaceMb(): int
    {
        return (int) floor(disk_free_space(Storage::path('')) / 1024 / 1024);
    }
}

<?php

namespace App\Jobs;

use App\Models\ManagedDatabase;
use App\Models\PanelTask;
use App\Models\Website;
use App\Services\Audit;
use App\Services\ManagedDatabases;
use App\Services\PanelHelper;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Runs a slow panel action in the queue, so the web request returns at once.
 * The task row shows the state to the owner.
 */
class RunPanelTask implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1200;

    public int $tries = 1;

    public function __construct(public int $taskId) {}

    public function handle(PanelHelper $helper, ManagedDatabases $databases): void
    {
        $task = PanelTask::find($this->taskId);

        if ($task === null || $task->status !== PanelTask::STATUS_QUEUED) {
            return;
        }

        $task->update(['status' => PanelTask::STATUS_RUNNING]);

        try {
            $result = match ($task->type) {
                'wordpress' => $this->wordpress($task, $helper, $databases),
                'wordpress-uninstall' => $this->wordpressUninstall($task, $helper, $databases),
                'panel-update' => $this->panelUpdate($task, $helper),
                'panel-rollback' => $this->panelRollback($task, $helper),
                'php-setup' => $this->phpSetup($helper),
                'restore-drill' => $this->restoreDrill(),
                default => throw new RuntimeException('Unknown task type.'),
            };

            $this->save($task, [
                'status' => PanelTask::STATUS_OK,
                'result' => $result,
                'message' => (string) ($result['message'] ?? 'Done.'),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            $this->save($task, [
                'status' => PanelTask::STATUS_FAILED,
                'message' => $exception->getMessage(),
            ]);
        }

        // An update or a rollback changed the panel files. The worker must
        // load the new code, but only after the result above is saved.
        if (in_array($task->type, ['panel-update', 'panel-rollback'], true)) {
            try {
                $helper->run('panel:restart-worker');
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /**
     * A rollback puts an older panel database back, so this task row can be
     * gone. Make a new row, so the page still shows the result.
     *
     * @param  array<string, mixed>  $data
     */
    private function save(PanelTask $task, array $data): void
    {
        $data['finished_at'] = now();

        if (PanelTask::whereKey($task->id)->exists()) {
            $task->update($data);

            return;
        }

        PanelTask::create([
            'user_id' => $task->user_id,
            'type' => $task->type,
            'payload' => $task->payload,
        ] + $data);
    }

    /**
     * @return array<string, mixed>
     */
    private function wordpress(PanelTask $task, PanelHelper $helper, ManagedDatabases $databases): array
    {
        $payload = $task->payload ?? [];
        $website = Website::find((int) ($payload['website_id'] ?? 0));

        if ($website === null) {
            throw new RuntimeException('The website does not exist.');
        }

        if ($task->user_id !== null && ! $task->user?->isAdmin() && $website->user_id !== $task->user_id) {
            throw new RuntimeException('The website belongs to another account.');
        }

        $name = (string) ($payload['name'] ?? '');
        $adminPassword = (string) ($payload['admin_password'] ?? '');
        $title = (string) ($payload['title'] ?? '');
        $email = (string) ($payload['email'] ?? '');
        $adminUser = filled($payload['admin_user'] ?? null) ? (string) $payload['admin_user'] : 'admin';
        $locale = filled($payload['locale'] ?? null) ? (string) $payload['locale'] : 'en_US';
        $prefix = filled($payload['table_prefix'] ?? null) ? (string) $payload['table_prefix'] : 'wp_';
        $blogPublic = (int) ($payload['blog_public'] ?? 1) === 0 ? '0' : '1';

        if (preg_match('/^[a-z][a-z0-9_]{1,24}$/', $name) !== 1) {
            throw new RuntimeException('The database name is not valid.');
        }

        if (preg_match('/^[a-z0-9._-]{3,30}$/', $adminUser) !== 1) {
            throw new RuntimeException('The WordPress admin user is not valid.');
        }

        if (preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/', $locale) !== 1) {
            throw new RuntimeException('The WordPress language is not valid.');
        }

        if (preg_match('/^[A-Za-z0-9_]{1,12}$/', $prefix) !== 1) {
            throw new RuntimeException('The WordPress table prefix is not valid.');
        }

        // Check the database limit again here. The page checked it when the
        // task was queued, but the account can use its slots in the meantime.
        $owner = $website->user;

        if ($owner !== null && ! $owner->isAdmin() && $owner->package !== null) {
            $limit = (int) $owner->package->mysql_databases;
            $used = ManagedDatabase::where('user_id', $owner->id)->count();

            if ($used >= $limit) {
                throw new RuntimeException('The package '.$owner->package->name.' allows '.$limit.' MySQL '
                    .($limit === 1 ? 'database' : 'databases').'. Remove one first.');
            }
        }

        $dbPassword = $databases->create($name);

        try {
            $database = ManagedDatabase::create([
                'name' => $name,
                'username' => $databases->username($name),
                'user_id' => $website->user_id,
            ]);

            $helper->runLong(
                'wp:install',
                $website->domain,
                $database->name,
                $database->username,
                $dbPassword,
                $title,
                $email,
                $adminPassword,
                $adminUser,
                $locale,
                $prefix,
                $blogPublic,
            );
        } catch (Throwable $exception) {
            try {
                $databases->drop($name, $databases->username($name));
            } catch (Throwable) {
                // The install error is the one that matters.
            }

            throw $exception;
        }

        Audit::log('wordpress.install', 'Installed WordPress on '.$website->domain);

        return [
            'message' => 'WordPress is installed on '.$website->domain.'.',
            'url' => 'http://'.$website->domain.'/wp-admin',
            'user' => $adminUser,
            'password' => $adminPassword,
            'database' => $database->name,
            'locale' => $locale,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function wordpressUninstall(PanelTask $task, PanelHelper $helper, ManagedDatabases $databases): array
    {
        $payload = $task->payload ?? [];
        $website = Website::find((int) ($payload['website_id'] ?? 0));

        if ($website === null) {
            throw new RuntimeException('The website does not exist.');
        }

        if ($task->user_id !== null && ! $task->user?->isAdmin() && $website->user_id !== $task->user_id) {
            throw new RuntimeException('The website belongs to another account.');
        }

        $databaseName = (string) ($payload['database'] ?? '');

        if ($databaseName !== '' && preg_match('/^[a-z][a-z0-9_]{1,24}$/', $databaseName) !== 1) {
            throw new RuntimeException('The database name is not valid.');
        }

        $helper->runLong('wp:uninstall', $website->domain);

        if ($databaseName !== '') {
            $database = ManagedDatabase::where('name', $databaseName)
                ->where('user_id', $website->user_id)
                ->first();

            if ($database !== null) {
                $databases->drop($database->name, $database->username);
                $database->delete();
            }
        }

        Audit::log('wordpress.uninstall', 'Removed WordPress from '.$website->domain);

        return [
            'message' => 'WordPress is removed from '.$website->domain.'. The site folder has the default page again.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function panelUpdate(PanelTask $task, PanelHelper $helper): array
    {
        $source = (string) ($task->payload['source'] ?? '');

        if ($source === '') {
            throw new RuntimeException('The update folder is missing.');
        }

        $work = null;

        if (str_starts_with($source, 'https://')) {
            [$source, $work] = $this->downloadUpdate($source);
        }

        try {
            $output = $helper->runLong('panel:update', $source);

            return [
                'message' => 'The panel is updated.',
                'output' => trim($output),
            ];
        } finally {
            if ($work !== null) {
                $this->removeFolder($work);
            }
        }
    }

    /**
     * Download an archive from a private source with the token, unpack it in
     * the system temp folder and return the folder that holds the panel files.
     * The temp folder is outside the panel folder, so the file copy and the
     * backup do not touch it. Without a token the root helper downloads a
     * public archive itself.
     *
     * @return array{0: string, 1: ?string}
     */
    private function downloadUpdate(string $source): array
    {
        $token = trim((string) config('panel.token'));
        $repo = trim((string) config('panel.repo'));

        if ($token === '') {
            if (str_starts_with($source, 'https://api.github.com/')) {
                throw new RuntimeException('Set PANEL_TOKEN in the panel .env file to update.');
            }

            return [$source, null];
        }

        // An older update task can hold a public archive address.
        if (preg_match('#^https://github\.com/'.preg_quote($repo, '#').'/archive/refs/(?:heads|tags)/([A-Za-z0-9._/-]{1,80})\.tar\.gz$#', $source, $matches) === 1) {
            $source = 'https://api.github.com/repos/'.$repo.'/tarball/'.$matches[1];
        }

        $work = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR
            .'freenetly-panel-update-'.bin2hex(random_bytes(6));

        if (! mkdir($work, 0750, true)) {
            throw new RuntimeException('The update folder cannot be created in the temp folder.');
        }

        $archive = $work.'/source.tar.gz';

        try {
            $response = Http::withToken($token)
                ->withHeaders([
                    'Accept' => 'application/vnd.github+json',
                    'User-Agent' => 'FreeNetly-Panel',
                ])
                ->timeout(300)
                ->sink($archive)
                ->get($source);
        } catch (Throwable $exception) {
            $this->removeFolder($work);

            throw new RuntimeException('The update source cannot be reached: '.$exception->getMessage());
        }

        if (! $response->successful() || ! is_file($archive) || filesize($archive) < 100) {
            $this->removeFolder($work);

            throw new RuntimeException('The update download failed (HTTP '.$response->status().'). Check PANEL_TOKEN and the network.');
        }

        $unpacked = $work.'/unpacked';

        try {
            if (! mkdir($unpacked, 0750, true)) {
                throw new RuntimeException('The update folder cannot be created.');
            }

            if (class_exists(\PharData::class)) {
                (new \PharData($archive))->extractTo($unpacked);
            } else {
                (new Process(['tar', '-xzf', $archive, '-C', $unpacked]))->mustRun();
            }
        } catch (Throwable $exception) {
            $this->removeFolder($work);

            throw new RuntimeException('The update archive cannot be opened.');
        }

        $matches = glob($unpacked.'/*/artisan') ?: [];
        $folder = $matches === [] ? '' : dirname($matches[0]);

        if ($folder === '' || ! is_file($folder.'/deploy/freenetly-helper')) {
            $this->removeFolder($work);

            throw new RuntimeException('The update archive has no panel files.');
        }

        return [$folder, $work];
    }

    private function removeFolder(string $folder): void
    {
        if (! is_dir($folder)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            if ($item->isDir() && ! $item->isLink()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }

        @rmdir($folder);
    }

    /**
     * @return array<string, mixed>
     */
    private function panelRollback(PanelTask $task, PanelHelper $helper): array
    {
        $release = (string) ($task->payload['release'] ?? '');

        if ($release === '') {
            throw new RuntimeException('The release name is missing.');
        }

        $output = $helper->runLong('panel:rollback', $release);

        return [
            'message' => 'The panel is back to '.$release.'.',
            'output' => trim($output),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function phpSetup(PanelHelper $helper): array
    {
        $output = $helper->runLong('php:setup');

        Audit::log('package.php-setup', 'Installed PHP versions and ionCube Loader');

        return [
            'message' => 'The PHP versions and ionCube Loader are ready.',
            'output' => trim($output),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function restoreDrill(): array
    {
        $code = Artisan::call('panel:restore-drill');
        $output = trim(Artisan::output());

        if ($code !== 0) {
            throw new RuntimeException($output !== '' ? $output : 'The restore test failed.');
        }

        return [
            'message' => $output !== '' ? $output : 'The restore test is done.',
            'output' => $output,
        ];
    }
}

<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use Throwable;

/**
 * Publish the web server files of one site. With root the panel writes the
 * files, tests the configuration and reloads the servers. A failed test puts
 * the old files back. Without root the same steps become one host task.
 */
final class SitePublisher
{
    public function __construct(
        private readonly ConfigPublisher $publisher,
        private readonly HostConfigWriter $configs,
        private readonly HostExecutor $host,
        private readonly HostTaskService $tasks,
    ) {}

    /**
     * @return array{status: string, detail: string, files: array<int, string>, task: HostTask|null}
     */
    public function apply(Website $website, User $actor): array
    {
        $files = $this->publisher->siteFiles($website);
        $this->publisher->publish($website);
        $targets = array_keys($files);

        if (! $this->host->canManageHost()) {
            $task = $this->tasks->queue(
                $actor,
                'web',
                'Write and test the web server files for '.$website->domain,
                $this->pendingCommands($website, $files),
                $website,
            );

            return [
                'status' => 'pending',
                'detail' => count($files).' file(s) are ready in storage. Copying them into /etc, testing and reloading needs root. Task #'.$task->id.' holds the commands.',
                'files' => $targets,
                'task' => $task,
            ];
        }

        $key = 'site-'.$website->id;

        try {
            $this->configs->backup($key, $files);
            $applied = $this->configs->apply($files);
        } catch (Throwable $exception) {
            return [
                'status' => 'failed',
                'detail' => 'The files were not written: '.$exception->getMessage(),
                'files' => $targets,
                'task' => null,
            ];
        }

        $test = $this->host->testConfiguration();

        if ($test['status'] === 'failed') {
            $restored = $this->configs->restore($key);
            $this->host->reloadServices();

            return [
                'status' => 'rolled_back',
                'detail' => 'The configuration test failed, so '.$restored.' file(s) were put back and the servers were reloaded with the old files. '.$test['detail'],
                'files' => $targets,
                'task' => null,
            ];
        }

        $reload = $this->host->reloadServices();
        $this->configs->removeBackup($key);

        ActivityLog::record(
            'website.published',
            $website->domain.' was published to the web servers.',
            $website,
            ['files' => $applied, 'reload' => $reload['status']],
            $actor->email,
            $actor->id,
        );

        return [
            'status' => $reload['status'] === 'ok' ? 'ok' : 'warn',
            'detail' => $applied['written'].' file(s) written, '.$applied['enabled'].' site link(s) enabled. '.$test['detail'].' '.$reload['detail'],
            'files' => $targets,
            'task' => null,
        ];
    }

    /**
     * The same steps as a shell command for a host with root.
     *
     * @param  array<string, string>  $files
     * @return array<int, string>
     */
    private function pendingCommands(Website $website, array $files): array
    {
        $storage = storage_path('app/private/site-publish/'.$website->domain);

        if (! is_dir($storage)) {
            mkdir($storage, 0750, true);
        }

        $commands = [];
        $index = 0;

        foreach ($files as $target => $contents) {
            $source = $storage.'/'.$index.'-'.basename($target);
            file_put_contents($source, $contents);

            $commands[] = 'mkdir -p '.escapeshellarg(dirname($target));
            $commands[] = 'if [ -f '.escapeshellarg($target).' ]; then cp -a '.escapeshellarg($target).' '
                .escapeshellarg($target.'.freenetly-backup').'; fi';
            $commands[] = 'install -m 644 '.escapeshellarg($source).' '.escapeshellarg($target);

            $link = $this->configs->linkPath($target);

            if ($link !== null) {
                $commands[] = 'if [ ! -e '.escapeshellarg($link).' ]; then ln -s '
                    .escapeshellarg('../sites-available/'.basename($target)).' '.escapeshellarg($link).'; fi';
            }

            $index++;
        }

        $commands[] = 'nginx -t';
        $commands[] = 'apache2ctl configtest';
        $commands[] = 'systemctl reload nginx';
        $commands[] = 'systemctl reload apache2';

        return $commands;
    }
}

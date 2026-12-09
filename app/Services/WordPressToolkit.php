<?php

namespace App\Services;

use App\Models\AppInstall;
use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;

/**
 * Small WordPress jobs that run through wp-cli on the host.
 */
class WordPressToolkit
{
    public function __construct(
        private readonly HostTaskService $tasks,
        private readonly WebsiteFileService $files,
    ) {}

    public function updateCore(Website $website, User $actor): HostTask
    {
        return $this->queue($website, $actor, 'Update WordPress core', 'wp core update --path=%s');
    }

    public function updatePlugins(Website $website, User $actor): HostTask
    {
        return $this->queue($website, $actor, 'Update the WordPress plugins', 'wp plugin update --all --path=%s');
    }

    public function installed(Website $website): bool
    {
        return AppInstall::query()
            ->where('website_id', $website->id)
            ->where('app', 'wordpress')
            ->exists();
    }

    private function queue(Website $website, User $actor, string $label, string $pattern): HostTask
    {
        return $this->tasks->queue(
            $actor,
            'app',
            $label.' on '.$website->domain,
            sprintf($pattern, escapeshellarg($this->files->root($website))),
            $website,
        );
    }
}

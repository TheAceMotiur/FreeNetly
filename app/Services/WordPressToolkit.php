<?php

namespace App\Services;

use App\Models\AppInstall;
use App\Models\DatabaseInstance;
use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteBackup;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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

    /**
     * Download core and make the database. The password comes from the panel,
     * so a person never types a database password.
     *
     * @param  array<string, mixed>  $data
     */
    public function install(Website $website, User $actor, array $data): HostTask
    {
        $database = DatabaseInstance::query()->where('user_id', $website->user_id)->orderBy('id')->first();

        if (! $database instanceof DatabaseInstance) {
            throw ValidationException::withMessages(['database' => 'Make a database before you install WordPress.']);
        }

        $root = escapeshellarg($this->files->root($website));
        $admin = preg_replace('/[^a-z0-9._-]/i', '', (string) ($data['admin_user'] ?? 'admin')) ?: 'admin';

        return $this->tasks->queue($actor, 'app', 'Install WordPress on '.$website->domain, [
            'wp core download --path='.$root,
            'wp config create --path='.$root.' --dbname='.escapeshellarg($database->name)
                .' --dbuser='.escapeshellarg($database->username)
                .' --dbpass='.escapeshellarg($database->password).' --skip-check',
            'wp core install --path='.$root.' --url='.escapeshellarg('https://'.$website->domain)
                .' --title='.escapeshellarg((string) ($data['title'] ?? $website->domain))
                .' --admin_user='.escapeshellarg($admin)
                .' --admin_email='.escapeshellarg((string) ($data['admin_email'] ?? $actor->email))
                .' --admin_password='.escapeshellarg((string) ($data['admin_password'] ?? Str::password(20))),
            'wp rewrite structure '.escapeshellarg('/%postname%/').' --path='.$root,
        ], $website);
    }

    /**
     * Check the core files against the WordPress checksums.
     */
    public function verifyCore(Website $website, User $actor): HostTask
    {
        return $this->queue($website, $actor, 'Check the WordPress core files', 'wp core verify-checksums --path=%s');
    }

    /**
     * A backup, then the update. Rollback restores the backup.
     */
    public function updateWithRollback(Website $website, User $actor, WebsiteBackupService $backups): HostTask
    {
        $backups->create($website, $actor);

        return $this->tasks->queue($actor, 'app', 'Update WordPress and plugins on '.$website->domain, [
            'wp core update --path='.escapeshellarg($this->files->root($website)),
            'wp plugin update --all --path='.escapeshellarg($this->files->root($website)),
            'wp theme update --all --path='.escapeshellarg($this->files->root($website)),
        ], $website);
    }

    public function rollback(Website $website, User $actor, WebsiteBackup $backup, WebsiteBackupService $backups): HostTask
    {
        if ($backup->website_id !== $website->id) {
            throw ValidationException::withMessages(['backup' => 'This backup belongs to another site.']);
        }

        $backups->restore($backup);

        return $this->tasks->queue($actor, 'app', 'Roll back WordPress on '.$website->domain, [
            'echo '.escapeshellarg('Files restored from backup #'.$backup->id.'. Run wp core update --force if the database schema moved.'),
        ], $website);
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

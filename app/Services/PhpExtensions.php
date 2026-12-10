<?php

namespace App\Services;

use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * PHP extensions for one site. The panel keeps the list, writes an ini file
 * for the pool and turns the modules on or off for the PHP version.
 */
class PhpExtensions
{
    public function __construct(private readonly HostTaskService $tasks) {}

    /**
     * @var array<int, string>
     */
    public const KNOWN = [
        'bcmath', 'curl', 'exif', 'gd', 'imagick', 'intl', 'mbstring', 'mysqli', 'opcache',
        'pdo_mysql', 'redis', 'soap', 'sodium', 'xml', 'zip',
    ];

    /**
     * @param  array<int, string>  $names
     * @return array{task: HostTask, enabled: array<int, string>, disabled: array<int, string>}
     */
    public function set(Website $website, User $actor, array $names): array
    {
        $enabled = $this->clean($names);
        $previous = $this->current($website);
        $added = array_values(array_diff($enabled, $previous));
        $removed = array_values(array_diff($previous, $enabled));

        $website->forceFill(['php_extensions' => $enabled])->save();
        $this->writeIni($website, $enabled);

        $commands = [];

        foreach ($added as $name) {
            $commands[] = 'phpenmod -v '.escapeshellarg($website->php_version).' '.escapeshellarg($name);
        }

        foreach ($removed as $name) {
            $commands[] = 'phpdismod -v '.escapeshellarg($website->php_version).' '.escapeshellarg($name);
        }

        $commands[] = 'systemctl reload php'.$website->php_version.'-fpm';

        $task = $this->tasks->queue($actor, 'php', 'Set PHP extensions for '.$website->domain, $commands, $website);

        app(Auditor::class)->record($actor, 'site.php_extensions', $website, ['enabled' => $enabled]);

        return ['task' => $task, 'enabled' => $enabled, 'disabled' => $removed];
    }

    /**
     * @return array<int, string>
     */
    public function current(Website $website): array
    {
        return $this->clean((array) ($website->php_extensions ?? []));
    }

    /**
     * @return array<int, string>
     */
    public function catalog(): array
    {
        return self::KNOWN;
    }

    public function iniPath(Website $website): string
    {
        return storage_path('app/private/runtime/'.$website->domain.'/php-extensions.ini');
    }

    /**
     * @param  array<int, string>  $names
     */
    public function writeIni(Website $website, array $names): string
    {
        $path = $this->iniPath($website);
        File::ensureDirectoryExists(dirname($path), 0750, true);

        $lines = ['; Written by FreeNetly for '.$website->domain];

        foreach ($names as $name) {
            $lines[] = 'extension='.$name.'.so';
        }

        file_put_contents($path, implode(PHP_EOL, $lines).PHP_EOL);

        return $path;
    }

    /**
     * @param  array<int, string>  $names
     * @return array<int, string>
     */
    private function clean(array $names): array
    {
        $clean = [];

        foreach ($names as $name) {
            $name = strtolower(trim((string) $name));

            if (preg_match('/^[a-z0-9_]{2,32}$/', $name) !== 1) {
                throw ValidationException::withMessages(['extensions' => 'The extension name '.$name.' is not valid.']);
            }

            $clean[] = $name;
        }

        return array_values(array_unique($clean));
    }
}

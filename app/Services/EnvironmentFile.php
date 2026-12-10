<?php

namespace App\Services;

use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * The .env of a site, shown with the secrets masked. A save writes a local
 * copy and queues the install, so the host file never holds a masked value.
 */
class EnvironmentFile
{
    public const MASK = '********';

    /**
     * @var array<int, string>
     */
    private const SECRET_HINTS = ['KEY', 'SECRET', 'PASSWORD', 'PASS', 'TOKEN', 'SALT', 'DSN'];

    public function __construct(
        private readonly HostTaskService $tasks,
        private readonly WebsiteFileService $files,
    ) {}

    /**
     * @return array<int, array{key: string, value: string, secret: bool}>
     */
    public function payload(Website $website): array
    {
        $rows = [];

        foreach ((array) ($website->env ?? []) as $key => $value) {
            $secret = $this->isSecret((string) $key);

            $rows[] = [
                'key' => (string) $key,
                'value' => $secret ? self::MASK : (string) $value,
                'secret' => $secret,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => strcmp($a['key'], $b['key']));

        return $rows;
    }

    /**
     * @param  array<string, string>  $values
     */
    public function save(Website $website, User $actor, array $values): HostTask
    {
        $env = (array) ($website->env ?? []);

        foreach ($values as $key => $value) {
            $name = strtoupper(trim((string) $key));

            if (preg_match('/^[A-Z][A-Z0-9_]{1,63}$/', $name) !== 1) {
                throw ValidationException::withMessages(['env' => 'The name '.$name.' is not a valid variable name.']);
            }

            $value = (string) $value;

            if (str_contains($value, "\n") || str_contains($value, "\0") || strlen($value) > 4000) {
                throw ValidationException::withMessages(['env' => 'The value of '.$name.' has a character that is not allowed.']);
            }

            if ($value === self::MASK) {
                continue;
            }

            $env[$name] = $value;
        }

        $website->forceFill(['env' => $env])->save();
        $path = $this->write($website);

        return $this->tasks->queue($actor, 'app', 'Write the .env of '.$website->domain, [
            'install -m 640 '.escapeshellarg($path).' '.escapeshellarg(rtrim($this->files->root($website), '/').'/.env'),
            'systemctl restart freenas-'.$website->id.' 2>/dev/null || systemctl restart freenetly-'.$website->domain.' 2>/dev/null || true',
        ], $website);
    }

    public function render(Website $website): string
    {
        $lines = ['# Written by FreeNetly for '.$website->domain];

        foreach ((array) ($website->env ?? []) as $key => $value) {
            $lines[] = $key.'='.$this->quote((string) $value);
        }

        return implode(PHP_EOL, $lines).PHP_EOL;
    }

    public function write(Website $website): string
    {
        $path = storage_path('app/private/runtime/'.$website->domain.'/.env');
        File::ensureDirectoryExists(dirname($path), 0750, true);
        file_put_contents($path, $this->render($website));

        return $path;
    }

    private function isSecret(string $key): bool
    {
        foreach (self::SECRET_HINTS as $hint) {
            if (str_contains($key, $hint)) {
                return true;
            }
        }

        return false;
    }

    private function quote(string $value): string
    {
        return preg_match('/^[A-Za-z0-9_.:\/@-]*$/', $value) === 1
            ? $value
            : '"'.str_replace('"', '\"', $value).'"';
    }
}

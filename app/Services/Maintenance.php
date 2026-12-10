<?php

namespace App\Services;

use App\Enums\WebServerEngine;
use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * The maintenance switch of one site. Apache reads one small snippet from a
 * folder that is empty when the site is open, so nothing else must change.
 */
class Maintenance
{
    public function __construct(private readonly HostTaskService $tasks) {}

    public function supports(Website $website): bool
    {
        return in_array($website->engine, [WebServerEngine::Apache, WebServerEngine::Hybrid], true);
    }

    /**
     * @param  array<int, string>  $ips
     */
    public function set(Website $website, User $actor, bool $on, array $ips = [], ?string $note = null): HostTask
    {
        if (! $this->supports($website)) {
            throw ValidationException::withMessages([
                'maintenance' => 'Maintenance mode needs Apache. This site uses '.$website->engine->label().'.',
            ]);
        }

        $ips = array_values(array_filter(array_map(
            static fn (mixed $ip): string => trim((string) $ip),
            $ips,
        ), static fn (string $ip): bool => $ip !== ''));

        $website->forceFill([
            'maintenance_at' => $on ? ($website->maintenance_at ?? now()) : null,
            'maintenance_note' => $on ? $this->note($note) : null,
            'maintenance_ips' => $on && $ips !== [] ? $ips : null,
        ])->save();

        $directory = '/etc/apache2/freenetly/'.$website->domain;
        $target = $directory.'/20-maintenance.conf';

        if (! $on) {
            return $this->tasks->queue($actor, 'maintenance', 'Close the maintenance page of '.$website->domain, [
                'rm -f '.escapeshellarg($target),
                'apache2ctl configtest',
                'systemctl reload apache2',
            ], $website);
        }

        app(WebsiteFileService::class)->write($website, 'errors/maintenance.html', $this->page($website));

        $file = storage_path('app/private/maintenance/'.$website->domain.'.conf');
        File::ensureDirectoryExists(dirname($file), 0750, true);
        File::put($file, $this->rules($website));

        return $this->tasks->queue($actor, 'maintenance', 'Open maintenance mode for '.$website->domain, [
            'install -d -m 755 '.escapeshellarg($directory),
            'install -m 644 '.escapeshellarg($file).' '.escapeshellarg($target),
            'apache2ctl configtest',
            'systemctl reload apache2',
        ], $website);
    }

    /**
     * The page a visitor sees while the site is closed.
     */
    private function page(Website $website): string
    {
        $note = trim(strip_tags((string) $website->maintenance_note));
        $note = $note === '' ? 'This site is down for a short update.' : $note;

        return '<!doctype html><html><body><h1>Down for maintenance</h1><p>'.e($note).'</p></body></html>';
    }

    /**
     * The snippet Apache reads. Every address in the list still sees the site,
     * and certificate renewal keeps its path.
     */
    private function rules(Website $website): string
    {
        $lines = [
            '# Maintenance mode for '.$website->domain.' set by the FreeNetly control panel.',
            'RewriteEngine On',
            'ErrorDocument 503 /errors/maintenance.html',
            'RewriteCond %{REQUEST_URI} !^/\\.well-known/acme-challenge/',
        ];

        foreach ((array) ($website->maintenance_ips ?? []) as $ip) {
            $lines[] = 'RewriteCond %{REMOTE_ADDR} !='.preg_quote((string) $ip, '/');
        }

        $lines[] = 'RewriteRule ^ - [R=503,L]';

        return implode(PHP_EOL, $lines).PHP_EOL;
    }

    private function note(?string $note): ?string
    {
        $text = trim(strip_tags((string) $note));

        return $text === '' ? null : mb_substr($text, 0, 255);
    }
}

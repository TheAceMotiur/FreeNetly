<?php

namespace App\Services;

use App\Enums\WebServerEngine;
use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * The maintenance switch of one site. Nginx reads one small snippet from a
 * folder that is empty when the site is open, so nothing else must change.
 */
class Maintenance
{
    public function __construct(private readonly HostTaskService $tasks) {}

    public function supports(Website $website): bool
    {
        return in_array($website->engine, [WebServerEngine::Hybrid, WebServerEngine::Nginx], true);
    }

    /**
     * @param  array<int, string>  $ips
     */
    public function set(Website $website, User $actor, bool $on, array $ips = [], ?string $note = null): HostTask
    {
        if (! $this->supports($website)) {
            throw ValidationException::withMessages([
                'maintenance' => 'Maintenance mode needs the Nginx front. This site uses '.$website->engine->label().'.',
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

        $target = '/etc/nginx/snippets/'.$website->domain.'-maintenance.d/503.conf';

        if (! $on) {
            return $this->tasks->queue($actor, 'maintenance', 'Close the maintenance page of '.$website->domain, [
                'rm -f '.escapeshellarg($target),
                'nginx -t',
                'systemctl reload nginx',
            ], $website);
        }

        $file = storage_path('app/private/maintenance/'.$website->domain.'.conf');
        File::ensureDirectoryExists(dirname($file), 0750, true);
        File::put($file, $this->rules($website));

        return $this->tasks->queue($actor, 'maintenance', 'Open maintenance mode for '.$website->domain, [
            'install -d -m 755 '.escapeshellarg(dirname($target)),
            'install -m 644 '.escapeshellarg($file).' '.escapeshellarg($target),
            'nginx -t',
            'systemctl reload nginx',
        ], $website);
    }

    /**
     * The snippet Nginx reads. Every address in the list still sees the site,
     * and certificate renewal keeps its path.
     */
    private function rules(Website $website): string
    {
        $note = trim(strip_tags((string) $website->maintenance_note));
        $note = $note === '' ? 'This site is down for a short update.' : $note;
        $body = '<h1>Down for maintenance</h1><p>'.e(str_replace('\\', '', $note)).'</p>';

        $lines = [
            '# Maintenance mode for '.$website->domain.' set by the FreeNetly control panel.',
            'set $freenetly_maint 1;',
            'if ($request_uri ~ ^/\.well-known/acme-challenge/) { set $freenetly_maint 0; }',
        ];

        $ips = array_values((array) ($website->maintenance_ips ?? []));

        if ($ips !== []) {
            $pattern = implode('|', array_map(
                static fn (string $ip): string => preg_quote($ip, '/'),
                $ips,
            ));
            $lines[] = 'if ($remote_addr ~ "^('.$pattern.')$") { set $freenetly_maint 0; }';
        }

        $lines[] = 'if ($freenetly_maint = 1) { return 503 "<!doctype html><html><body>'.$body.'</body></html>"; }';

        return implode(PHP_EOL, $lines).PHP_EOL;
    }

    private function note(?string $note): ?string
    {
        $text = trim(strip_tags((string) $note));

        return $text === '' ? null : mb_substr($text, 0, 255);
    }
}

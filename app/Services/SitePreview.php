<?php

namespace App\Services;

use App\Enums\WebServerEngine;
use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A temporary address for a site before its own DNS points at this server.
 * The panel writes one Nginx server block that serves the site under
 * <token>.<preview host> and asks search engines to stay away.
 */
class SitePreview
{
    public function __construct(private readonly HostTaskService $tasks) {}

    /**
     * The domain the host points at this server for preview links.
     */
    public function host(): ?string
    {
        $host = strtolower(trim((string) config('panel.preview.host', '')));

        return $host === '' ? null : $host;
    }

    public function url(Website $website): ?string
    {
        $token = (string) $website->preview_token;
        $host = $this->host();

        if ($token === '' || $host === null) {
            return null;
        }

        return 'http://'.$token.'.'.$host;
    }

    public function supports(Website $website): bool
    {
        return in_array($website->engine, [WebServerEngine::Hybrid, WebServerEngine::Nginx], true);
    }

    public function enable(Website $website, User $actor): HostTask
    {
        $host = $this->host();

        if ($host === null) {
            throw ValidationException::withMessages([
                'preview' => 'Set PANEL_PREVIEW_HOST to the domain that points at this server, then try again.',
            ]);
        }

        if (! $this->supports($website)) {
            throw ValidationException::withMessages([
                'preview' => 'The preview link needs the Nginx front. This site uses '.$website->engine->label().'.',
            ]);
        }

        $token = (string) $website->preview_token ?: strtolower(Str::random(24));
        $website->forceFill(['preview_token' => $token])->save();

        $directory = storage_path('app/private/preview');
        File::ensureDirectoryExists($directory, 0750, true);

        $file = $directory.'/'.$token.'.conf';
        File::put($file, $this->config($website, $token, $host));

        $name = 'freenetly-preview-'.$token.'.conf';
        $available = '/etc/nginx/sites-available/'.$name;
        $enabled = '/etc/nginx/sites-enabled/'.$name;

        return $this->tasks->queue($actor, 'preview', 'Preview link for '.$website->domain, [
            'install -m 644 '.escapeshellarg($file).' '.escapeshellarg($available),
            'ln -sfn '.escapeshellarg($available).' '.escapeshellarg($enabled),
            'nginx -t',
            'systemctl reload nginx',
        ], $website);
    }

    /**
     * The name of the task that removes the preview block, or null when the
     * site had no preview link.
     */
    public function disable(Website $website, User $actor): ?HostTask
    {
        $token = (string) $website->preview_token;

        if ($token === '') {
            return null;
        }

        $website->forceFill(['preview_token' => null])->save();

        $file = storage_path('app/private/preview/'.$token.'.conf');

        if (is_file($file)) {
            @unlink($file);
        }

        $name = 'freenetly-preview-'.$token.'.conf';

        return $this->tasks->queue($actor, 'preview', 'Remove the preview link of '.$website->domain, [
            'rm -f '.escapeshellarg('/etc/nginx/sites-enabled/'.$name).' '.escapeshellarg('/etc/nginx/sites-available/'.$name),
            'nginx -t',
            'systemctl reload nginx',
        ], $website);
    }

    private function config(Website $website, string $token, string $host): string
    {
        $root = rtrim($website->document_root, '/');
        $socket = '/run/php/php'.$website->php_version.'-fpm.sock';

        $lines = [
            '# Preview of '.$website->domain.' before its DNS points here.',
            '# Made by the FreeNetly control panel. Remove it when the site is live.',
            'server {',
            '    listen 80;',
            '    listen [::]:80;',
            '    server_name '.$token.'.'.$host.';',
            '',
            '    root '.$root.';',
            '    index index.php index.html index.htm;',
            '',
            '    add_header X-Robots-Tag "noindex, nofollow" always;',
            '',
            '    location / {',
            '        try_files $uri $uri/ /index.php?$query_string;',
            '    }',
            '',
            '    location ~ \.php$ {',
            '        include fastcgi_params;',
            '        fastcgi_pass unix:'.$socket.';',
            '        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;',
            '    }',
            '',
            '    location ~ /\.(?!well-known).* {',
            '        deny all;',
            '    }',
            '',
            '    access_log /var/log/nginx/'.$token.'.access.log;',
            '    error_log /var/log/nginx/'.$token.'.error.log;',
            '}',
        ];

        return implode(PHP_EOL, $lines).PHP_EOL;
    }
}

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
 * The panel writes one Apache virtual host that serves the site under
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
        return in_array($website->engine, [WebServerEngine::Apache, WebServerEngine::Hybrid], true);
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
                'preview' => 'The preview link needs Apache. This site uses '.$website->engine->label().'.',
            ]);
        }

        $token = (string) $website->preview_token ?: strtolower(Str::random(24));
        $website->forceFill(['preview_token' => $token])->save();

        $directory = storage_path('app/private/preview');
        File::ensureDirectoryExists($directory, 0750, true);

        $file = $directory.'/'.$token.'.conf';
        File::put($file, $this->config($website, $token, $host));

        $name = 'freenetly-preview-'.$token.'.conf';
        $available = '/etc/apache2/sites-available/'.$name;
        $enabled = '/etc/apache2/sites-enabled/'.$name;

        return $this->tasks->queue($actor, 'preview', 'Preview link for '.$website->domain, [
            'install -m 644 '.escapeshellarg($file).' '.escapeshellarg($available),
            'ln -sfn '.escapeshellarg($available).' '.escapeshellarg($enabled),
            'apache2ctl configtest',
            'systemctl reload apache2',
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
            'rm -f '.escapeshellarg('/etc/apache2/sites-enabled/'.$name).' '.escapeshellarg('/etc/apache2/sites-available/'.$name),
            'apache2ctl configtest',
            'systemctl reload apache2',
        ], $website);
    }

    private function config(Website $website, string $token, string $host): string
    {
        $root = rtrim($website->document_root, '/');
        $socket = '/run/php/php'.$website->php_version.'-fpm.sock';

        $lines = [
            '# Preview of '.$website->domain.' before its DNS points here.',
            '# Made by the FreeNetly control panel. Remove it when the site is live.',
            '<VirtualHost *:80>',
            '    ServerName '.$token.'.'.$host,
            '    DocumentRoot "'.$root.'"',
            '',
            '    <Directory "'.$root.'">',
            '        Options -Indexes +FollowSymLinks',
            '        AllowOverride All',
            '        Require all granted',
            '    </Directory>',
            '',
            '    Header always set X-Robots-Tag "noindex, nofollow"',
            '',
            '    <FilesMatch \\.php$>',
            '        SetHandler "proxy:unix:'.$socket.'|fcgi://localhost"',
            '    </FilesMatch>',
            '',
            '    ErrorLog "/var/log/apache2/'.$token.'-error.log"',
            '    CustomLog "/var/log/apache2/'.$token.'-access.log" combined',
            '</VirtualHost>',
        ];

        return implode(PHP_EOL, $lines).PHP_EOL;
    }
}

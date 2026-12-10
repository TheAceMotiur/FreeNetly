<?php

namespace App\Services;

use App\Enums\WebServerEngine;
use App\Models\Website;
use Illuminate\Support\Facades\Storage;

final class ConfigPublisher
{
    public function __construct(private readonly WebServerConfigGenerator $generator) {}

    /**
     * Write every virtual host to storage/app/generated/<engine>/.
     *
     * Hybrid sites produce two files because the front and backend servers
     * read different syntax: <domain>-nginx.conf and <domain>-apache.conf.
     */
    public function publishAll(): int
    {
        $published = 0;

        Website::query()->each(function (Website $website) use (&$published): void {
            $this->publish($website);
            $published++;
        });

        return $published;
    }

    public function publish(Website $website): string
    {
        if ($website->engine === WebServerEngine::Hybrid) {
            Storage::disk('local')->put(
                $this->hybridPath($website, 'nginx'),
                $this->generator->hybridFront($website),
            );
            Storage::disk('local')->put(
                $this->hybridPath($website, 'apache'),
                $this->generator->hybridBackend($website),
            );

            return $this->hybridPath($website, 'nginx');
        }

        $path = 'generated/'.$website->engine->value.'/'.$website->configFilename();

        Storage::disk('local')->put($path, $this->generator->generate($website));

        return $path;
    }

    public function hybridPath(Website $website, string $server): string
    {
        return 'generated/hybrid/'.$website->domain.'-'.$server.'.conf';
    }

    /**
     * The files the host actually reads: one Nginx front and one Apache
     * backend per hybrid site, plus the loopback listener Apache needs.
     *
     * @return array<string, string> target path => contents
     */
    public function hostFiles(): array
    {
        $files = [
            '/etc/apache2/conf-available/freenetly-ports.conf' => $this->portsFile(),
        ];

        Website::query()->each(function (Website $website) use (&$files): void {
            if ($website->engine !== WebServerEngine::Hybrid) {
                return;
            }

            $name = $website->configFilename();

            $files['/etc/nginx/sites-available/'.$name] = $this->generator->hybridFront($website);
            $files['/etc/apache2/sites-available/'.$name] = $this->generator->hybridBackend($website);
        });

        return $files;
    }

    /**
     * The host files for one site only, so a single site can be published
     * without touching the others.
     *
     * @return array<string, string> target path => contents
     */
    public function siteFiles(Website $website): array
    {
        $name = $website->configFilename();

        if ($website->engine === WebServerEngine::Hybrid) {
            return [
                '/etc/apache2/conf-available/freenetly-ports.conf' => $this->portsFile(),
                '/etc/nginx/sites-available/'.$name => $this->generator->hybridFront($website),
                '/etc/apache2/sites-available/'.$name => $this->generator->hybridBackend($website),
            ];
        }

        return [
            rtrim($website->engine->configDirectory(), '/').'/'.$name => $this->generator->generate($website),
        ];
    }

    private function portsFile(): string
    {
        $backend = (int) config('panel.stack.components.apache.port', 8080);

        return "# Written by the FreeNetly control panel.\n# Nginx owns 80 and 443; Apache answers on loopback only.\nListen 127.0.0.1:".$backend."\n";
    }
}

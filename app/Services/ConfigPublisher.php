<?php

namespace App\Services;

use App\Models\Website;
use Illuminate\Support\Facades\Storage;

final class ConfigPublisher
{
    public function __construct(private readonly WebServerConfigGenerator $generator) {}

    /**
     * Write every virtual host to storage/app/generated/<engine>/.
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
        $path = 'generated/apache/'.$website->configFilename();

        Storage::disk('local')->put($path, $this->generator->generate($website));

        return $path;
    }

    /**
     * The files the host actually reads: one Apache virtual host per site.
     *
     * @return array<string, string> target path => contents
     */
    public function hostFiles(): array
    {
        $files = [];

        Website::query()->each(function (Website $website) use (&$files): void {
            $files['/etc/apache2/sites-available/'.$website->configFilename()] = $this->generator->generate($website);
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
        return [
            '/etc/apache2/sites-available/'.$website->configFilename() => $this->generator->generate($website),
        ];
    }
}

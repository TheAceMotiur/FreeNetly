<?php

namespace App\Services;

use App\Models\PanelSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * The update page reads the releases from the update source. The admin picks
 * the release type: stable or beta. The root helper downloads the
 * archive of the release. Only the panel's own source is allowed.
 */
class UpdateSource
{
    public const CHANNELS = ['stable', 'beta'];

    public const CHANNEL_SETTING = 'update.channel';

    public const DEFAULT_CHANNEL = 'stable';

    private const CACHE_KEY = 'panel.update.releases';

    private const CACHE_MINUTES = 10;

    /**
     * The release type the panel follows. The admin sets it on the update page.
     */
    public function channel(): string
    {
        $channel = strtolower(trim((string) PanelSetting::get(self::CHANNEL_SETTING, self::DEFAULT_CHANNEL)));

        return in_array($channel, self::CHANNELS, true) ? $channel : self::DEFAULT_CHANNEL;
    }

    public function saveChannel(string $channel): string
    {
        $channel = strtolower(trim($channel));

        if (! in_array($channel, self::CHANNELS, true)) {
            throw new RuntimeException('Use stable or beta for the release type.');
        }

        PanelSetting::put(self::CHANNEL_SETTING, $channel);

        return $channel;
    }

    /**
     * @return array{
     *     repo: string,
     *     channel: string,
     *     channels: array<string, array{label: string, tag: string, when: string, newer: bool, found: bool, url: string}>,
     *     error: string
     * }
     */
    public function page(bool $fresh = false): array
    {
        $repo = $this->repo();

        $channels = [];

        foreach (self::CHANNELS as $name) {
            $channels[$name] = [
                'label' => ucfirst($name),
                'tag' => '',
                'when' => '',
                'newer' => false,
                'found' => false,
                'url' => '',
            ];
        }

        $page = [
            'repo' => $repo,
            'channel' => $this->channel(),
            'channels' => $channels,
            'error' => '',
        ];

        if ($repo === '') {
            $page['error'] = 'No update source is set. Set PANEL_REPO in the panel .env file.';

            return $page;
        }

        $releases = $this->releases($fresh);

        if (is_string($releases)) {
            $page['error'] = $releases;

            return $page;
        }

        foreach ($releases as $release) {
            $name = $this->channelOf($release);
            $tag = (string) ($release['tag_name'] ?? '');

            if (preg_match('/^[A-Za-z0-9._-]{1,40}$/', $tag) !== 1) {
                continue;
            }

            if ($channels[$name]['found']
                && version_compare(ltrim($tag, 'vV'), ltrim($channels[$name]['tag'], 'vV'), '<=')) {
                continue;
            }

            $channels[$name] = [
                'label' => ucfirst($name),
                'tag' => $tag,
                'when' => (string) ($release['published_at'] ?? ''),
                'newer' => $this->isNewer($tag),
                'found' => true,
                'url' => $this->archive('tags', $tag),
            ];
        }

        $page['channels'] = $channels;

        if (! in_array(true, array_column($channels, 'found'), true)) {
            $page['error'] = 'The update source has no release yet. Try again later.';
        }

        return $page;
    }

    /**
     * The newest release of one type, for the update button.
     *
     * @return array{tag: string, url: string}|null
     */
    public function latestRelease(string $channel): ?array
    {
        if ($this->repo() === '' || ! in_array($channel, self::CHANNELS, true)) {
            return null;
        }

        $releases = $this->releases();

        if (is_string($releases)) {
            return null;
        }

        $best = null;

        foreach ($releases as $release) {
            if ($this->channelOf($release) !== $channel) {
                continue;
            }

            $tag = (string) ($release['tag_name'] ?? '');

            if (preg_match('/^[A-Za-z0-9._-]{1,40}$/', $tag) !== 1) {
                continue;
            }

            if ($best === null || version_compare(ltrim($tag, 'vV'), ltrim($best['tag'], 'vV'), '>')) {
                $best = ['tag' => $tag, 'url' => $this->archive('tags', $tag)];
            }
        }

        return $best;
    }

    /**
     * The release type of one GitHub release. A beta release has new code
     * changes that are not fully checked yet. A tag or name with beta, rc or
     * alpha, or a prerelease mark, is a beta release. Every other release is
     * stable: a well-checked release.
     *
     * @param  array<string, mixed>  $release
     */
    public function channelOf(array $release): string
    {
        $text = strtolower((string) ($release['tag_name'] ?? '').' '.(string) ($release['name'] ?? ''));

        if (str_contains($text, 'alpha') || str_contains($text, 'beta') || preg_match('/(^|[^a-z])rc[0-9]*([^a-z]|$)/', $text) === 1) {
            return 'beta';
        }

        if (! empty($release['prerelease'])) {
            return 'beta';
        }

        return 'stable';
    }

    /**
     * True when the address is an archive of the panel's own update source.
     * No network call is made, so the form check cannot fail on a slow link.
     */
    public function isDownload(string $url): bool
    {
        $repo = $this->repo();

        if ($repo === '' || str_contains($url, '..')) {
            return false;
        }

        if (preg_match('#^https://github\\.com/'.preg_quote($repo, '#').'/archive/refs/(tags|heads)/[A-Za-z0-9._/-]{1,80}\\.tar\\.gz$#', $url) === 1) {
            return true;
        }

        // A private page gives an API address that needs the token.
        return preg_match('#^https://api\\.github\\.com/repos/'.preg_quote($repo, '#').'/tarball/[A-Za-z0-9._/-]{1,80}$#', $url) === 1;
    }

    public function repo(): string
    {
        $repo = trim((string) config('panel.repo'));

        return preg_match('#^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$#', $repo) === 1 ? $repo : '';
    }

    public function ref(): string
    {
        $ref = trim((string) config('panel.ref', 'main'));

        if (preg_match('#^[A-Za-z0-9._/-]{1,80}$#', $ref) !== 1 || str_contains($ref, '..')) {
            return 'main';
        }

        return $ref;
    }

    public function token(): string
    {
        return trim((string) config('panel.token'));
    }

    /**
     * The release list of the update source. An error text comes back when
     * the source cannot be read. The list is kept for a few minutes, so the
     * page reloads during an update do not use up the GitHub request limit.
     *
     * @return list<array<string, mixed>>|string
     */
    private function releases(bool $fresh = false): array|string
    {
        if (! $fresh) {
            $cached = Cache::get(self::CACHE_KEY);

            if (is_array($cached)) {
                return array_values(array_filter($cached, 'is_array'));
            }
        }

        $client = Http::withHeaders([
            'Accept' => 'application/vnd.github+json',
            'User-Agent' => 'FreeNetly-Panel',
        ])->timeout(10);

        if ($this->token() !== '') {
            $client = $client->withToken($this->token());
        }

        try {
            $response = $client->get('https://api.github.com/repos/'.$this->repo().'/releases?per_page=50');
        } catch (Throwable $exception) {
            return 'The update source cannot be reached: '.$exception->getMessage();
        }

        if ($response->failed()) {
            return $response->status() === 404
                ? ($this->token() === ''
                    ? 'The update source has no release yet, or it is private and PANEL_TOKEN is missing in the panel .env file.'
                    : 'The update source has no release yet.')
                : 'The update source answered with HTTP '.$response->status().'. Try again later.';
        }

        $data = $response->json();

        if (! is_array($data)) {
            return [];
        }

        // Also accept one release object in place of a list.
        if (isset($data['tag_name'])) {
            $data = [$data];
        }

        $data = array_values(array_filter($data, 'is_array'));

        Cache::put(self::CACHE_KEY, $data, now()->addMinutes(self::CACHE_MINUTES));

        return $data;
    }

    private function archive(string $kind, string $name): string
    {
        if ($this->token() !== '') {
            return 'https://api.github.com/repos/'.$this->repo().'/tarball/'.$name;
        }

        return 'https://github.com/'.$this->repo().'/archive/refs/'.$kind.'/'.$name.'.tar.gz';
    }

    private function isNewer(string $tag): bool
    {
        return version_compare(ltrim($tag, 'vV'), ltrim((string) config('panel.version'), 'vV'), '>');
    }
}

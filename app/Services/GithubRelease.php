<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The update page reads the newest release from GitHub. The root helper
 * downloads the archive. Only the panel's own GitHub page is allowed.
 */
class GithubRelease
{
    /**
     * @return array{
     *     repo: string,
     *     tag: string,
     *     when: string,
     *     newer: bool,
     *     error: string,
     *     sources: list<array{label: string, url: string}>
     * }
     */
    public function page(): array
    {
        $repo = $this->repo();

        $page = [
            'repo' => $repo,
            'tag' => '',
            'when' => '',
            'newer' => false,
            'error' => '',
            'sources' => [],
        ];

        if ($repo === '') {
            $page['error'] = 'No GitHub page is set. Set PANEL_GITHUB_REPO in the panel .env file, or use the local update folder.';

            return $page;
        }

        // The branch is always a choice, because a project can publish files
        // without release tags.
        $page['sources'][] = [
            'label' => 'Update to the newest files on '.$this->ref(),
            'url' => $this->archive('heads', $this->ref()),
        ];

        $client = Http::withHeaders([
            'Accept' => 'application/vnd.github+json',
            'User-Agent' => 'FreeNetly-Panel',
        ])->timeout(10);

        if ($this->token() !== '') {
            $client = $client->withToken($this->token());
        }

        try {
            $response = $client->get('https://api.github.com/repos/'.$repo.'/releases/latest');
        } catch (Throwable $exception) {
            $page['error'] = 'GitHub cannot be reached: '.$exception->getMessage();

            return $page;
        }

        if ($response->failed()) {
            $page['error'] = $response->status() === 404
                ? ($this->token() === ''
                    ? 'The GitHub page has no release yet, or it is private and PANEL_GITHUB_TOKEN is missing in the panel .env file. The branch update installs the newest files.'
                    : 'The GitHub page has no release yet. The branch update installs the newest files.')
                : 'GitHub answered with HTTP '.$response->status().'. Try again later, or use the branch update.';

            return $page;
        }

        $data = $response->json();
        $tag = is_array($data) ? (string) ($data['tag_name'] ?? '') : '';

        if (! preg_match('/^[A-Za-z0-9._-]{1,40}$/', $tag)) {
            $page['error'] = 'The newest GitHub release has no usable tag. Use the branch update.';

            return $page;
        }

        $page['tag'] = $tag;
        $page['when'] = (string) ($data['published_at'] ?? '');
        $page['newer'] = $this->isNewer($tag);

        array_unshift($page['sources'], [
            'label' => 'Update to release '.$tag,
            'url' => $this->archive('tags', $tag),
        ]);

        return $page;
    }

    /**
     * True when the address is an archive of the panel's own GitHub page.
     * No network call is made, so the form check cannot fail on a slow link.
     */
    public function isDownload(string $url): bool
    {
        $repo = $this->repo();

        if ($repo === '' || str_contains($url, '..')) {
            return false;
        }

        if (preg_match('#^https://github\.com/'.preg_quote($repo, '#').'/archive/refs/(tags|heads)/[A-Za-z0-9._/-]{1,80}\.tar\.gz$#', $url) === 1) {
            return true;
        }

        // A private page gives an API address that needs the token.
        return preg_match('#^https://api\.github\.com/repos/'.preg_quote($repo, '#').'/tarball/[A-Za-z0-9._/-]{1,80}$#', $url) === 1;
    }

    /**
     * The address the plain "Update panel" button uses when the old local
     * update folder is gone.
     */
    public function defaultSource(): string
    {
        return $this->repo() === '' ? '' : $this->archive('heads', $this->ref());
    }

    public function repo(): string
    {
        $repo = trim((string) config('panel.github_repo'));

        return preg_match('#^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$#', $repo) === 1 ? $repo : '';
    }

    public function ref(): string
    {
        $ref = trim((string) config('panel.github_ref', 'main'));

        if (preg_match('#^[A-Za-z0-9._/-]{1,80}$#', $ref) !== 1 || str_contains($ref, '..')) {
            return 'main';
        }

        return $ref;
    }

    public function token(): string
    {
        return trim((string) config('panel.github_token'));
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

<?php

namespace App\Services;

use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteRedirect;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Path redirects for one site. The rows are the source of truth; the vhost
 * lines are made from them, so a redirect is never lost on a restart.
 */
class RedirectManager
{
    /**
     * @var array<int, int>
     */
    public const CODES = [301, 302, 307, 308];

    /**
     * @param  array{from_path: string, to_url: string, status_code?: int|string|null}  $data
     */
    public function add(Website $website, User $actor, array $data): WebsiteRedirect
    {
        $from = $this->normalisePath((string) ($data['from_path'] ?? ''));
        $to = trim((string) ($data['to_url'] ?? ''));
        $code = (int) ($data['status_code'] ?? 301);

        if (preg_match('#^(https?://|/)#', $to) !== 1) {
            throw ValidationException::withMessages(['to_url' => 'Use a full address or a path that starts with "/".']);
        }

        if (! in_array($code, self::CODES, true)) {
            throw ValidationException::withMessages(['status_code' => 'Use 301, 302, 307 or 308.']);
        }

        if ($website->redirects()->where('from_path', $from)->exists()) {
            throw ValidationException::withMessages(['from_path' => 'This path already has a redirect.']);
        }

        $redirect = $website->redirects()->create([
            'from_path' => $from,
            'to_url' => $to,
            'status_code' => $code,
            'active' => true,
        ]);

        app(Auditor::class)->record($actor, 'site.redirect', $website, ['from' => $from, 'to' => $to]);

        return $redirect;
    }

    public function remove(Website $website, User $actor, int $id): void
    {
        $redirect = $website->redirects()->whereKey($id)->firstOrFail();
        $from = $redirect->from_path;
        $redirect->delete();

        app(Auditor::class)->record($actor, 'site.redirect.removed', $website, ['from' => $from]);
    }

    /**
     * @return Collection<int, WebsiteRedirect>
     */
    public function forWebsite(Website $website): Collection
    {
        return $website->redirects()->orderBy('from_path')->get();
    }

    /**
     * @return array<int, string>
     */
    public function nginxLines(Website $website): array
    {
        $lines = [];

        foreach ($this->forWebsite($website)->where('active', true) as $redirect) {
            $lines[] = '    location = '.$redirect->from_path.' {';
            $lines[] = '        return '.$redirect->status_code.' '.$redirect->to_url.';';
            $lines[] = '    }';
        }

        return $lines;
    }

    /**
     * @return array<int, string>
     */
    public function apacheLines(Website $website): array
    {
        $lines = [];

        foreach ($this->forWebsite($website)->where('active', true) as $redirect) {
            $lines[] = '    Redirect '.$redirect->status_code.' '.$redirect->from_path.' '.$redirect->to_url;
        }

        return $lines;
    }

    /**
     * @return array<int, string>
     */
    public function lighttpdLines(Website $website): array
    {
        $pairs = $this->forWebsite($website)
            ->where('active', true)
            ->map(fn (WebsiteRedirect $redirect): string => '"^'.preg_quote($redirect->from_path, '/').'$" => "'.$redirect->to_url.'"')
            ->values()
            ->all();

        return $pairs === [] ? [] : ['    url.redirect = ( '.implode(', ', $pairs).' )'];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function payload(Website $website): array
    {
        return $this->forWebsite($website)->map(fn (WebsiteRedirect $redirect): array => [
            'id' => $redirect->id,
            'from' => $redirect->from_path,
            'to' => $redirect->to_url,
            'code' => $redirect->status_code,
            'active' => (bool) $redirect->active,
        ])->values()->all();
    }

    private function normalisePath(string $path): string
    {
        $path = trim($path);

        if ($path === '' || $path[0] !== '/') {
            throw ValidationException::withMessages(['from_path' => 'The old path must start with "/".']);
        }

        if (str_contains($path, '..') || str_contains($path, ' ') || strlen($path) > 190) {
            throw ValidationException::withMessages(['from_path' => 'The old path has a character that is not allowed.']);
        }

        return $path;
    }
}

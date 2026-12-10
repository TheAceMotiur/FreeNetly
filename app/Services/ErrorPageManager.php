<?php

namespace App\Services;

use App\Models\ErrorPage;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * A page of the account for each HTTP error code. The HTML is written into
 * the site folder and the vhost points at it, so the page also works when the
 * application itself is down.
 */
class ErrorPageManager
{
    public function __construct(private readonly WebsiteFileService $files) {}

    public function set(Website $website, User $actor, int $code, string $body): ErrorPage
    {
        if (! in_array($code, ErrorPage::CODES, true)) {
            throw ValidationException::withMessages(['status_code' => 'Use one of the codes '.implode(', ', ErrorPage::CODES).'.']);
        }

        if (trim($body) === '' || strlen($body) > 200000) {
            throw ValidationException::withMessages(['body' => 'The page needs content and may not pass 200 KB.']);
        }

        $page = ErrorPage::query()->updateOrCreate(
            ['website_id' => $website->id, 'status_code' => $code],
            ['body' => $body],
        );

        $this->files->write($website, 'errors/'.$code.'.html', $body);
        app(Auditor::class)->record($actor, 'site.error_page', $website, ['code' => $code]);

        return $page;
    }

    public function clear(Website $website, User $actor, int $code): void
    {
        ErrorPage::query()->where('website_id', $website->id)->where('status_code', $code)->delete();
        File::delete($this->files->root($website).'/errors/'.$code.'.html');
        app(Auditor::class)->record($actor, 'site.error_page.removed', $website, ['code' => $code]);
    }

    /**
     * @return Collection<int, ErrorPage>
     */
    public function forWebsite(Website $website): Collection
    {
        return ErrorPage::query()->where('website_id', $website->id)->orderBy('status_code')->get();
    }

    /**
     * @return array<int, string>
     */
    public function nginxLines(Website $website): array
    {
        return $this->forWebsite($website)
            ->map(fn (ErrorPage $page): string => '    error_page '.$page->status_code.' /errors/'.$page->status_code.'.html;')
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function apacheLines(Website $website): array
    {
        return $this->forWebsite($website)
            ->map(fn (ErrorPage $page): string => '    ErrorDocument '.$page->status_code.' /errors/'.$page->status_code.'.html')
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function payload(Website $website): array
    {
        return $this->forWebsite($website)->map(fn (ErrorPage $page): array => [
            'code' => $page->status_code,
            'size' => strlen($page->body),
        ])->values()->all();
    }
}

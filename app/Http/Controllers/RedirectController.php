<?php

namespace App\Http\Controllers;

use App\Models\SiteRule;
use App\Models\Website;
use App\Services\Audit;
use App\Services\SiteRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use RuntimeException;

/**
 * The redirects of all domains of one account. The rules are Apache rules
 * and use the same store as the site tools page.
 */
class RedirectController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $websites = $this->websites($request);

        return view('domains.redirects', [
            'websites' => $websites,
            'rules' => SiteRule::with('website')
                ->where('kind', 'redirect')
                ->whereIn('website_id', $websites->pluck('id'))
                ->latest()
                ->get(),
            'codes' => SiteRules::REDIRECT_CODES,
        ]);
    }

    public function store(Request $request, SiteRules $rules): RedirectResponse
    {
        $data = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'path' => ['required', 'string', 'max:190'],
            'target' => ['required', 'string', 'max:255'],
            'code' => ['required', 'integer', 'in:'.implode(',', SiteRules::REDIRECT_CODES)],
        ]);

        $website = Website::findOrFail($data['website_id']);
        $this->authorizeSite($request, $website);

        $path = trim($data['path']);
        $target = trim($data['target']);

        if (! str_starts_with($path, '/')) {
            return back()->withInput()->withErrors(['path' => 'The path must start with a slash, for example /old-page.']);
        }

        if (preg_match('~^https?://[^\s]+$~i', $target) !== 1) {
            return back()->withInput()->withErrors(['target' => 'Use a full address that starts with http:// or https://.']);
        }

        try {
            $rules->add($website, 'redirect', $path, $target, (int) $data['code']);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The redirect could not be saved: '.$exception->getMessage());
        }

        Audit::log('domain.redirect', 'Added a redirect from '.$website->domain.$path.' to '.$target);

        return redirect()->route('redirects.index')
            ->with('status', 'The redirect from '.$website->domain.$path.' is saved.');
    }

    public function destroy(Request $request, int $rule, SiteRules $rules): RedirectResponse
    {
        $row = SiteRule::with('website')->where('kind', 'redirect')->findOrFail($rule);
        $website = $row->website;

        if ($website === null) {
            $row->delete();

            return redirect()->route('redirects.index')->with('status', 'The redirect is removed.');
        }

        $this->authorizeSite($request, $website);

        $from = $website->domain.$row->path;
        $row->delete();

        try {
            $rules->apply($website);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The redirect is removed, but Apache refused the change: '.$exception->getMessage());
        }

        Audit::log('domain.redirect.delete', 'Removed the redirect from '.$from);

        return redirect()->route('redirects.index')->with('status', 'The redirect from '.$from.' is removed.');
    }

    /**
     * @return Collection<int, Website>
     */
    private function websites(Request $request)
    {
        $user = $request->user();

        return Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('domain')
            ->get();
    }

    private function authorizeSite(Request $request, Website $website): void
    {
        $user = $request->user();

        abort_unless($user->isAdmin() || $website->user_id === $user->id, 403);
    }
}

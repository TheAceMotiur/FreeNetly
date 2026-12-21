<?php

namespace App\Http\Controllers;

use App\Models\Subdomain;
use App\Models\Website;
use App\Services\Audit;
use App\Services\AutoSsl;
use App\Services\DomainGuard;
use App\Services\Subdomains;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class SubdomainController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('domains.subdomains', [
            'subdomains' => Subdomain::with('website')
                ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
                ->latest()
                ->get(),
            'websites' => Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
                ->orderBy('domain')
                ->get(),
        ]);
    }

    public function store(Request $request, Subdomains $subdomains, DomainGuard $guard, AutoSsl $ssl): RedirectResponse
    {
        $data = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'prefix' => ['required', 'string', 'max:63', 'regex:/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/i'],
            'https' => ['nullable', 'boolean'],
        ]);

        $website = Website::findOrFail($data['website_id']);
        $this->authorizeSite($request, $website);

        $prefix = strtolower(trim($data['prefix']));
        $domain = $prefix.'.'.$website->domain;

        if (strlen($domain) > 253) {
            return back()->withInput()->with('error', 'The subdomain name is too long.');
        }

        if (in_array($prefix, ['www', 'ns1', 'ns2'], true)) {
            return back()->withInput()->with('error', 'The name '.$prefix.' is used by the site itself. Pick another name.');
        }

        if ($problem = $guard->conflict($domain)) {
            return back()->withInput()->with('error', $problem);
        }

        try {
            $subdomain = $subdomains->create($website->user, $website, $prefix);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The subdomain could not be created: '.$exception->getMessage());
        }

        $sslNote = '';

        if ($request->boolean('https')) {
            $result = $ssl->subdomain($subdomain);
            $sslNote = $result['ok']
                ? ' HTTPS is on with a Let\'s Encrypt certificate.'
                : ' HTTPS is not on yet. '.$result['message'].' You can press Enable HTTPS on the subdomain later.';
        }

        Audit::log('subdomain.create', 'Created the subdomain '.$subdomain->domain.' for '.$website->domain);

        return redirect()->route('subdomains.index')
            ->with('status', 'The subdomain '.$domain.' is ready. Its files are in '.$subdomain->documentRoot().'.'.$sslNote);
    }

    public function secure(Request $request, Subdomain $subdomain, AutoSsl $ssl): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $subdomain->user_id === $user->id, 403);

        $result = $ssl->subdomain($subdomain);

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        return redirect()->route('subdomains.index')
            ->with('status', 'HTTPS is on for '.$subdomain->domain.'. The certificate renews automatically.');
    }

    public function destroy(Request $request, Subdomain $subdomain, Subdomains $subdomains): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $subdomain->user_id === $user->id, 403);

        $domain = $subdomain->domain;

        try {
            $subdomains->delete($subdomain);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The subdomain could not be removed: '.$exception->getMessage());
        }

        Audit::log('subdomain.delete', 'Removed the subdomain '.$domain);

        return redirect()->route('subdomains.index')
            ->with('status', 'The subdomain '.$domain.' is removed. Its files stay in the folder of the parent site.');
    }

    private function authorizeSite(Request $request, Website $website): void
    {
        $user = $request->user();

        abort_unless($user->isAdmin() || $website->user_id === $user->id, 403);
    }
}

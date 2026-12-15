<?php

namespace App\Http\Controllers;

use App\Models\ParkedDomain;
use App\Models\Website;
use App\Services\Audit;
use App\Services\DomainGuard;
use App\Services\ParkedDomains;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class ParkedDomainController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('parked.index', [
            'parked' => ParkedDomain::with('website')
                ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
                ->latest()
                ->get(),
            'websites' => Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
                ->orderBy('domain')
                ->get(),
            'package' => $user->package,
        ]);
    }

    public function store(Request $request, ParkedDomains $parked, DomainGuard $guard): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'domain' => ['required', 'string', 'max:253', 'regex:'.Website::DOMAIN_REGEX],
        ]);

        $website = Website::findOrFail($data['website_id']);
        abort_unless($user->isAdmin() || $website->user_id === $user->id, 403);

        $domain = strtolower(trim($data['domain']));

        if ($domain === $website->domain) {
            return back()->withInput()->with('error', 'The domain '.$domain.' is already used.');
        }

        $owner = $website->user ?? $user;
        $package = $owner->package;

        if ($package !== null && ParkedDomain::where('user_id', $owner->id)->count() >= $package->parked_domains) {
            return back()->with('error', 'The package allows '.$package->parked_domains.' parked domains.');
        }

        if ($problem = $guard->conflict($domain)) {
            return back()->withInput()->with('error', $problem);
        }

        try {
            $parked->park($owner, $website, $domain);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The domain could not be parked: '.$exception->getMessage());
        }

        Audit::log('domain.park', 'Parked '.$domain.' on '.$website->domain);

        return back()->with('status', 'The domain '.$domain.' now shows the site '.$website->domain.'.');
    }

    public function destroy(Request $request, ParkedDomain $parkedDomain, ParkedDomains $parked): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $parkedDomain->user_id === $user->id, 403);

        try {
            $parked->unpark($parkedDomain);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The domain could not be removed: '.$exception->getMessage());
        }

        Audit::log('domain.unpark', 'Removed parked domain '.$parkedDomain->domain);

        return back()->with('status', 'The parked domain '.$parkedDomain->domain.' is removed.');
    }
}

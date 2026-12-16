<?php

namespace App\Http\Controllers;

use App\Models\DnsZone;
use App\Models\ParkedDomain;
use App\Models\Subdomain;
use App\Models\Website;
use App\Services\PhpVersions;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The Domain group home page and the two add forms.
 */
class DomainController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $websites = Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('domain')
            ->get();
        $parked = ParkedDomain::with('website')
            ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('domain')
            ->get();
        $subdomains = Subdomain::with('website')
            ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('domain')
            ->get();

        $zoneNames = DnsZone::whereIn('domain', $websites->pluck('domain')
            ->merge($parked->pluck('domain')))
            ->pluck('domain');

        return view('domains.index', [
            'websites' => $websites,
            'parked' => $parked,
            'subdomains' => $subdomains,
            'zoneNames' => $zoneNames,
            'user' => $user,
        ]);
    }

    public function add(Request $request): View
    {
        return $this->form($request, false);
    }

    public function addon(Request $request): View
    {
        return $this->form($request, true);
    }

    private function form(Request $request, bool $addon): View
    {
        $user = $request->user();
        $package = $user->package;
        $siteCount = Website::where('user_id', $user->id)->count();
        $addonUsed = Website::where('user_id', $user->id)
            ->when(filled($user->domain), fn ($query) => $query->where('domain', '!=', $user->domain))
            ->count();

        return view('domains.add', [
            'addon' => $addon,
            'phpVersions' => PhpVersions::available(),
            'package' => $package,
            'siteCount' => $siteCount,
            'addonUsed' => $addonUsed,
            'limitReached' => $package !== null && $siteCount >= $package->maxWebsites(),
        ]);
    }
}

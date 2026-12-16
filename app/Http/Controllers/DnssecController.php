<?php

namespace App\Http\Controllers;

use App\Models\DnsZone;
use App\Models\ParkedDomain;
use App\Models\Website;
use App\Services\Audit;
use App\Services\Dnssec;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class DnssecController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $siteDomains = Website::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('domain')
            ->pluck('domain');
        $parkedDomains = ParkedDomain::when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('domain')
            ->pluck('domain');
        $ownedDomains = $siteDomains->merge($parkedDomains)->unique()->values();

        return view('domains.dnssec', [
            'zones' => DnsZone::whereIn('domain', $ownedDomains)->orderBy('domain')->get(),
            'missingZones' => $ownedDomains->diff(DnsZone::whereIn('domain', $ownedDomains)->pluck('domain'))->values(),
        ]);
    }

    public function enable(Request $request, DnsZone $zone, Dnssec $dnssec): RedirectResponse
    {
        $this->authorizeZone($request, $zone);

        try {
            $dnssec->enable($zone);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'DNSSEC could not be turned on for '.$zone->domain.': '.$exception->getMessage());
        }

        Audit::log('dns.dnssec.enable', 'Enabled DNSSEC for '.$zone->domain);

        return redirect()->route('dnssec.index')
            ->with('status', $zone->dnssec_ds
                ? 'DNSSEC is on for '.$zone->domain.'. Copy the DS record to your registrar.'
                : 'DNSSEC is on for '.$zone->domain.'. BIND is making the keys. Use "Refresh DS record" in a moment.');
    }

    public function refresh(Request $request, DnsZone $zone, Dnssec $dnssec): RedirectResponse
    {
        $this->authorizeZone($request, $zone);

        if (! $zone->dnssec_enabled) {
            return back()->with('error', 'Turn DNSSEC on for '.$zone->domain.' first.');
        }

        try {
            $dnssec->refresh($zone);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The DS record could not be read: '.$exception->getMessage());
        }

        return redirect()->route('dnssec.index')
            ->with('status', $zone->fresh()->dnssec_ds
                ? 'The DS record of '.$zone->domain.' is up to date.'
                : 'BIND has not written the keys yet. Wait a minute, then refresh again.');
    }

    public function disable(Request $request, DnsZone $zone, Dnssec $dnssec): RedirectResponse
    {
        $this->authorizeZone($request, $zone);

        try {
            $dnssec->disable($zone);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'DNSSEC could not be turned off for '.$zone->domain.': '.$exception->getMessage());
        }

        Audit::log('dns.dnssec.disable', 'Disabled DNSSEC for '.$zone->domain);

        return redirect()->route('dnssec.index')
            ->with('status', 'DNSSEC is off for '.$zone->domain.'. Remove the DS record at your registrar too.');
    }

    private function authorizeZone(Request $request, DnsZone $zone): void
    {
        abort_unless($zone->isOwnedBy($request->user()), 404);
    }
}

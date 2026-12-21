<?php

namespace App\Http\Controllers;

use App\Models\Subdomain;
use App\Models\Website;
use App\Services\ApacheSites;
use App\Services\Audit;
use App\Services\AutoSsl;
use App\Services\PanelCertificate;
use App\Services\SiteCertificates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * The SSL / HTTPS page of the user panel and of WHM.
 *
 * It lists every website and subdomain with its certificate state and lets
 * the owner or the admin ask Let's Encrypt for HTTPS or switch HTTPS only on.
 */
class SslController extends Controller
{
    public function index(Request $request, SiteCertificates $certificates): View
    {
        return $this->page($request, $certificates);
    }

    public function adminIndex(Request $request, SiteCertificates $certificates, PanelCertificate $panel): View
    {
        $status = [
            'present' => false,
            'subject' => '',
            'issuer' => '',
            'until' => '',
            'days' => 0,
            'self_signed' => true,
            'hostname' => '',
        ];
        $panelError = null;

        try {
            $status = $panel->status();
        } catch (RuntimeException $exception) {
            $panelError = $exception->getMessage();
        }

        return $this->page($request, $certificates, [
            'isAdminArea' => true,
            'panelStatus' => $status,
            'panelError' => $panelError,
        ]);
    }

    public function secureWebsite(Request $request, Website $website, AutoSsl $ssl): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $result = $ssl->website($website);

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        return redirect()->route($this->areaRoute($request, 'index'))
            ->with('status', 'HTTPS is on for '.$website->domain.'. The certificate renews automatically.');
    }

    public function secureSubdomain(Request $request, Subdomain $subdomain, AutoSsl $ssl): RedirectResponse
    {
        $this->authorizeSubdomain($request, $subdomain);

        $result = $ssl->subdomain($subdomain);

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        return redirect()->route($this->areaRoute($request, 'index'))
            ->with('status', 'HTTPS is on for '.$subdomain->domain.'. The certificate renews automatically.');
    }

    public function httpsOnly(Request $request, Website $website, ApacheSites $sites): RedirectResponse
    {
        $this->authorizeWebsite($request, $website);

        $on = ! $website->force_https;

        if ($on && ! $website->https) {
            return back()->with('error', 'Turn HTTPS on before you send every visitor to HTTPS.');
        }

        try {
            $sites->forceHttps($website->domain, $on);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'Could not change the HTTPS setting: '.$exception->getMessage());
        }

        $website->update(['force_https' => $on]);

        Audit::log('site.https-only', ($on ? 'Enabled' : 'Disabled').' HTTPS only for '.$website->domain);

        return redirect()->route($this->areaRoute($request, 'index'))
            ->with('status', $on
                ? $website->domain.' now sends every visitor to HTTPS.'
                : $website->domain.' answers on HTTP and HTTPS again.');
    }

    public function renew(SiteCertificates $certificates): RedirectResponse
    {
        try {
            $certificates->renew();
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The renewal run failed: '.$exception->getMessage());
        }

        Audit::log('certificate.renew', 'Ran certbot renew for the site certificates');

        return redirect()->route('admin.ssl.index')
            ->with('status', 'The renewal run is done. Read the days left below.');
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function page(Request $request, SiteCertificates $certificates, array $extra = []): View
    {
        $user = $request->user();

        $websites = Website::with('user')
            ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('domain')
            ->get();

        $subdomains = Subdomain::with('website')
            ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('domain')
            ->get();

        $certs = [];
        $certError = null;

        try {
            foreach ($certificates->list() as $row) {
                $certs[$row['domain']] = $row;
            }
        } catch (RuntimeException $exception) {
            $certError = $exception->getMessage();
        }

        return view('ssl.index', array_merge([
            'isAdminArea' => $request->routeIs('admin.ssl.*'),
            'websites' => $websites,
            'subdomains' => $subdomains,
            'certs' => $certs,
            'certError' => $certError,
        ], $extra));
    }

    private function authorizeWebsite(Request $request, Website $website): void
    {
        $user = $request->user();

        abort_unless($user->isAdmin() || $website->user_id === $user->id, 403);
    }

    private function authorizeSubdomain(Request $request, Subdomain $subdomain): void
    {
        $user = $request->user();

        abort_unless($user->isAdmin() || $subdomain->user_id === $user->id, 403);
    }

    private function areaRoute(Request $request, string $suffix): string
    {
        return ($request->routeIs('admin.*') ? 'admin.ssl.' : 'ssl.').$suffix;
    }
}

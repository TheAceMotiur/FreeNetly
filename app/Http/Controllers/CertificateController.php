<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Services\Audit;
use App\Services\PanelCertificate;
use App\Services\SiteCertificates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * WHM page for the certificate of the panel ports 2083 and 2087.
 */
class CertificateController extends Controller
{
    public function index(PanelCertificate $certificate, SiteCertificates $sites): View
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
        $error = null;

        try {
            $status = $certificate->status();
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }

        $siteCertificates = [];
        $sitesError = null;

        try {
            $siteCertificates = $sites->list();
        } catch (RuntimeException $exception) {
            $sitesError = $exception->getMessage();
        }

        return view('admin.certificate.index', [
            'status' => $status,
            'error' => $error,
            'siteCertificates' => $siteCertificates,
            'sitesError' => $sitesError,
        ]);
    }

    /**
     * Run certbot renew now for every site certificate.
     */
    public function renew(SiteCertificates $sites): RedirectResponse
    {
        try {
            $sites->renew();
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The renewal run failed: '.$exception->getMessage());
        }

        Audit::log('certificate.renew', 'Ran certbot renew for the site certificates');

        return redirect()->route('admin.certificate.index')
            ->with('status', 'The renewal run is done. Read the days left below.');
    }

    public function store(Request $request, PanelCertificate $certificate): RedirectResponse
    {
        $data = $request->validate([
            'certificate' => ['required', 'string', 'max:65535'],
            'key' => ['required', 'string', 'max:65535'],
        ]);

        try {
            $certificate->install($data['certificate'], $data['key']);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The certificate is not installed: '.$exception->getMessage());
        }

        Audit::log('certificate.install', 'Installed a panel certificate by hand');

        return redirect()->route('admin.certificate.index')
            ->with('status', 'The certificate is installed. Open the panel again to check the browser.');
    }

    public function letsencrypt(Request $request, PanelCertificate $certificate): RedirectResponse
    {
        $data = $request->validate([
            'hostname' => ['required', 'string', 'max:253', 'regex:'.Website::DOMAIN_REGEX],
            'email' => ['required', 'string', 'email', 'max:190'],
        ]);

        try {
            $certificate->request(strtolower($data['hostname']), strtolower($data['email']));
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The request failed: '.$exception->getMessage());
        }

        Audit::log('certificate.letsencrypt', 'Asked Let\'s Encrypt for '.$data['hostname']);

        return redirect()->route('admin.certificate.index')
            ->with('status', 'The trusted certificate is installed for '.$data['hostname'].'.');
    }
}

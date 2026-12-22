<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\BillingLicense;
use App\Services\PanelPorts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LicenseController extends Controller
{
    public function show(Request $request, BillingLicense $license): View
    {
        $state = $license->state();
        $url = $license->billingUrl();

        return view('license.show', [
            'adminPanel' => PanelPorts::isAdminPort($request),
            'state' => $state,
            'status' => $state['status'],
            'serverIp' => $license->serverIp(),
            'billingUrl' => $url,
            'licenseKey' => $license->licenseKey(),
            'hasApiKey' => $license->hasApiKey(),
            'manageUrl' => $url !== '' ? $url.'/licenses' : null,
            'pricingUrl' => $url !== '' ? $url.'/pricing' : null,
        ]);
    }

    public function activate(Request $request, BillingLicense $license): RedirectResponse
    {
        $data = $request->validate([
            'license_key' => ['required', 'string', 'max:100'],
            'billing_url' => ['nullable', 'string', 'max:200', 'url:http,https'],
            'api_key' => ['nullable', 'string', 'max:200'],
        ]);

        $result = $license->activate(
            $data['license_key'],
            (string) ($data['billing_url'] ?? ''),
            (string) ($data['api_key'] ?? ''),
        );

        if (! $result['ok']) {
            return back()->withInput($request->only('license_key', 'billing_url'))->with('error', $result['message']);
        }

        Audit::log('license.activate', 'Activated the panel license');

        return redirect()->route('dashboard')->with('status', $result['message']);
    }

    public function check(BillingLicense $license): RedirectResponse
    {
        $state = $license->state(true);

        if ($state['allowed']) {
            return redirect()->route('license.show')
                ->with('status', $state['warning'] ?: 'The license is valid. This server IP is activated.');
        }

        return redirect()->route('license.show')
            ->with('error', $state['message'] ?: 'The license is not active.');
    }
}

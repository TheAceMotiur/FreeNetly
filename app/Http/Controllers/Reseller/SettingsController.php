<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * White-label details for a reseller: company name, colour, support address,
 * a panel domain and the nameservers its client zones use.
 */
class SettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $this->currentUser($request);

        return Inertia::render('reseller/Settings', [
            'settings' => [
                'companyName' => $user->company_name,
                'supportEmail' => $user->support_email,
                'brandColor' => $user->brand_color ?: '#0f766e',
                'panelDomain' => $user->panel_domain,
                'ns1' => $user->ns1,
                'ns2' => $user->ns2,
                'brandLogo' => $user->brand_logo,
            ],
            'panelDomainHint' => $request->getHost(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $this->currentUser($request);

        $data = $request->validate([
            'company_name' => ['nullable', 'string', 'max:80'],
            'support_email' => ['nullable', 'email', 'max:120'],
            'brand_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'panel_domain' => [
                'nullable',
                'string',
                'max:253',
                'regex:/^(?!-)[a-z0-9-]{1,63}(\.[a-z0-9-]{1,63})+$/i',
                Rule::unique('users', 'panel_domain')->ignore($user->id),
            ],
            'ns1' => ['nullable', 'string', 'max:253'],
            'ns2' => ['nullable', 'string', 'max:253'],
            'brand_logo' => ['nullable', 'url', 'max:255'],
        ]);

        $user->forceFill([
            'company_name' => $data['company_name'] ?? null,
            'support_email' => $data['support_email'] ?? null,
            'brand_color' => $data['brand_color'] ?? null,
            'panel_domain' => isset($data['panel_domain']) ? strtolower($data['panel_domain']) : null,
            'ns1' => $data['ns1'] ?? null,
            'ns2' => $data['ns2'] ?? null,
            'brand_logo' => $data['brand_logo'] ?? null,
        ])->save();

        ActivityLog::record(
            'reseller.branding',
            $user->email.' updated the reseller branding.',
            $user,
            [],
            $user->email,
            $user->id,
        );

        return back()->with('success', 'Reseller settings saved.');
    }
}

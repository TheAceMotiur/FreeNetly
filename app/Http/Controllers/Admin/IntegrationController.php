<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\IntegrationException;
use App\Http\Controllers\Controller;
use App\Models\WhmPackage;
use App\Services\FreeNetlyClient;
use App\Services\PolarClient;
use App\Services\ResellerClubClient;
use App\Support\Activity;
use App\Support\InboundEmail;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class IntegrationController extends Controller
{
    public function index(FreeNetlyClient $freenetly, ResellerClubClient $resellerclub, PolarClient $polar): View
    {
        $panel = [
            'configured' => $freenetly->configured(),
            'url' => $freenetly->baseUrl(),
            'username' => $freenetly->username(),
            'has_password' => $freenetly->password() !== '',
            'has_token' => $freenetly->token() !== '',
            'insecure' => $freenetly->insecure(),
            'mode' => $freenetly->modeLabel(),
            'ok' => null,
            'message' => null,
        ];
        $accounts = [];

        if ($panel['configured']) {
            try {
                $accounts = $freenetly->accounts();
                $panel['ok'] = true;
                $panel['mode'] = $freenetly->modeLabel();
                $panel['message'] = count($accounts).' account(s) loaded from the panel ('.$panel['mode'].').';

                if ($freenetly->usesWhm() && $panel['mode'] === 'FreeNetly API') {
                    $panel['message'] .= ' WHM is not available on this server, so OneNetly uses the FreeNetly API. You can clear the WHM username and WHM password.';
                }
            } catch (IntegrationException $exception) {
                $panel['ok'] = false;
                $panel['message'] = $exception->getMessage();
            }
        } else {
            $panel['message'] = 'Add the panel URL, WHM username and the WHM password or API token below to connect.';
        }

        $registrar = [
            'configured' => $resellerclub->configured(),
            'environment' => $resellerclub->environment(),
            'base_url' => $resellerclub->baseUrl(),
            'reseller_id' => $resellerclub->resellerId(),
            'has_key' => $resellerclub->apiKey() !== '',
            'nameservers' => $resellerclub->nameservers(),
            'message' => $resellerclub->configured()
                ? 'Ready to sell domains through ResellerClub.'
                : 'Add the reseller ID and API key below to sell domains through ResellerClub.',
        ];

        $polarInfo = [
            'configured' => $polar->configured(),
            'environment' => $polar->environment(),
            'has_token' => $polar->accessToken() !== '',
            'has_webhook' => $polar->webhookSecret() !== '',
            'product_id' => (string) config('polar.product_id'),
            'webhook_url' => route('webhooks.polar'),
        ];

        $inboundInfo = [
            'reply_domain' => (string) Settings::get('inbound_reply_domain', ''),
            'effective_domain' => InboundEmail::replyDomain(),
            'has_secret' => InboundEmail::secret() !== '',
            'webhook_url' => InboundEmail::webhookUrl(),
            'enabled' => InboundEmail::enabled(),
        ];

        return view('admin.integrations.index', [
            'panel' => $panel,
            'accounts' => $accounts,
            'packages' => WhmPackage::orderBy('name')->get(),
            'registrar' => $registrar,
            'polar' => $polarInfo,
            'inbound' => $inboundInfo,
        ]);
    }

    public function updateFreeNetly(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['nullable', 'url', 'max:255'],
            'username' => ['nullable', 'string', 'max:120'],
            'password' => ['nullable', 'string', 'max:500'],
            'token' => ['nullable', 'string', 'max:500'],
            'insecure' => ['nullable', 'boolean'],
        ]);

        Settings::set('freenetly_url', rtrim(trim((string) ($data['url'] ?? '')), '/'));
        Settings::set('freenetly_username', trim((string) ($data['username'] ?? '')));

        if (trim((string) ($data['password'] ?? '')) !== '') {
            Settings::set('freenetly_password', (string) $data['password']);
        }

        if (trim((string) ($data['token'] ?? '')) !== '') {
            Settings::set('freenetly_token', (string) $data['token']);
        }

        Settings::set('freenetly_insecure', $request->boolean('insecure') ? '1' : null);

        Activity::log('integration.freenetly', 'Saved FreeNetly / WHM panel details.');

        return back()->with('status', 'FreeNetly details saved.');
    }

    public function updateResellerClub(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reseller_id' => ['nullable', 'string', 'max:120'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'environment' => ['required', 'in:sandbox,test,live'],
            'ns1' => ['nullable', 'string', 'max:255'],
            'ns2' => ['nullable', 'string', 'max:255'],
        ]);

        Settings::set('resellerclub_reseller_id', (string) ($data['reseller_id'] ?? ''));

        if (trim((string) ($data['api_key'] ?? '')) !== '') {
            Settings::set('resellerclub_api_key', (string) $data['api_key']);
        }

        Settings::set('resellerclub_env', (string) $data['environment']);
        Settings::set('resellerclub_ns1', (string) ($data['ns1'] ?? ''));
        Settings::set('resellerclub_ns2', (string) ($data['ns2'] ?? ''));

        Activity::log('integration.resellerclub', 'Saved ResellerClub details ('.$data['environment'].').');

        return back()->with('status', 'ResellerClub details saved.');
    }

    public function testPanel(FreeNetlyClient $freenetly): RedirectResponse
    {
        if (! $freenetly->configured()) {
            return back()->with('error', 'Add the panel URL, WHM username and the WHM password or API token first.');
        }

        $errors = [];

        try {
            $accounts = $freenetly->accounts();
            $message = 'Connection works ('.$freenetly->modeLabel().'). '.count($accounts).' account(s) found.';

            if ($freenetly->usesWhm() && $freenetly->modeLabel() === 'FreeNetly API') {
                $message .= ' WHM is not available on this server, so OneNetly uses the FreeNetly API. You can clear the WHM username and WHM password.';
            }

            return back()->with('status', $message);
        } catch (IntegrationException $exception) {
            $errors[] = $freenetly->modeLabel().': '.$exception->getMessage();
        }

        // WHM failed. If a panel token is saved, try the legacy FreeNetly API too.
        if ($freenetly->usesWhm() && $freenetly->token() !== '') {
            try {
                $accounts = $freenetly->legacyAccounts();

                return back()->with('status', 'Connection works with the FreeNetly API (/api/v1). '.count($accounts).' account(s) found. Clear the WHM username and the WHM password, then save, to use this mode.');
            } catch (IntegrationException $exception) {
                $errors[] = 'FreeNetly API: '.$exception->getMessage();
            }
        }

        return back()->with('error', 'Connection failed. '.implode(' | ', $errors));
    }

    public function syncPackages(FreeNetlyClient $freenetly): RedirectResponse
    {
        if (! $freenetly->configured()) {
            return back()->with('error', 'Connect the FreeNetly / WHM panel first in Integrations.');
        }

        try {
            $rows = $freenetly->packages();
        } catch (IntegrationException $exception) {
            return back()->with('error', 'Package sync failed. '.$exception->getMessage());
        }

        $names = [];

        foreach ($rows as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $remoteId = trim((string) ($row['id'] ?? $name));

            if ($name === '') {
                continue;
            }

            WhmPackage::updateOrCreate(['name' => $name], ['remote_id' => $remoteId]);
            $names[] = $name;
        }

        if ($names !== []) {
            WhmPackage::whereNotIn('name', $names)->delete();
        }

        Activity::log('integration.freenetly.packages', 'Synced '.count($names).' hosting package(s) from the panel.');

        if ($names === []) {
            return back()->with('status', 'The panel returned no hosting packages. Create packages in WHM (Packages) first, then sync again.');
        }

        return back()->with('status', 'Synced '.count($names).' package(s): '.implode(', ', $names).'. Pick one on each hosting plan.');
    }

    public function updatePolar(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'environment' => ['required', 'in:sandbox,production'],
            'access_token' => ['nullable', 'string', 'max:500'],
            'webhook_secret' => ['nullable', 'string', 'max:500'],
            'product_id' => ['nullable', 'string', 'max:120'],
        ]);

        Settings::set('polar_environment', $data['environment']);

        if (trim((string) ($data['access_token'] ?? '')) !== '') {
            Settings::set('polar_access_token', (string) $data['access_token']);
        }

        if (trim((string) ($data['webhook_secret'] ?? '')) !== '') {
            Settings::set('polar_webhook_secret', (string) $data['webhook_secret']);
        }

        Settings::set('polar_product_id', trim((string) ($data['product_id'] ?? '')));

        Activity::log('integration.polar', 'Saved Polar details ('.$data['environment'].').');

        return back()->with('status', 'Polar details saved.');
    }

    public function testPolar(PolarClient $polar): RedirectResponse
    {
        if (! $polar->configured()) {
            return back()->with('error', 'Add the Polar access token first.');
        }

        try {
            return back()->with('status', $polar->testConnection());
        } catch (IntegrationException $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    /**
     * Open the user panel or webmail of one live panel account.
     */
    public function login(string $account, string $service, FreeNetlyClient $freenetly): RedirectResponse
    {
        if (! in_array($service, ['panel', 'webmail'], true)) {
            abort(404);
        }

        try {
            $login = $freenetly->loginUrl($account, $service === 'webmail' ? 'webmail' : 'cpanel', $account);
        } catch (IntegrationException $exception) {
            return back()->with('error', 'Auto login failed. '.$exception->getMessage());
        }

        return redirect()->away($login['url']);
    }

    public function suspend(string $account, FreeNetlyClient $freenetly): RedirectResponse
    {
        try {
            return back()->with('status', $freenetly->suspendAccount($account));
        } catch (IntegrationException $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function resume(string $account, FreeNetlyClient $freenetly): RedirectResponse
    {
        try {
            return back()->with('status', $freenetly->resumeAccount($account));
        } catch (IntegrationException $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function updateInbound(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reply_domain' => ['nullable', 'string', 'max:190', 'regex:/^[a-z0-9.-]+\.[a-z]{2,}$/i'],
        ], [
            'reply_domain.regex' => 'Use a domain name like replies.onenetly.com.',
        ]);

        Settings::set('inbound_reply_domain', strtolower(trim((string) ($data['reply_domain'] ?? ''))));
        Activity::log('integration.inbound_email', 'Saved the email reply domain.');

        return back()->with('status', 'Email reply settings saved.');
    }

    public function generateInboundSecret(): RedirectResponse
    {
        Settings::set('inbound_email_secret', Str::random(40));
        Activity::log('integration.inbound_email', 'New inbound email webhook secret created.');

        return back()->with('status', 'New webhook secret created. Copy the webhook URL to your mail forwarding rule.');
    }

    public function testRegistrar(ResellerClubClient $resellerclub): RedirectResponse
    {
        try {
            $sample = $resellerclub->testConnection();
            $status = reset($sample) ?: 'no answer';

            return back()->with('status', 'ResellerClub connection works ('.$resellerclub->environment().'). Test lookup answered: '.$status.'.');
        } catch (IntegrationException $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }
}

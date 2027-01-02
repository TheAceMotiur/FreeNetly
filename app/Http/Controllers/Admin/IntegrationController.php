<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\IntegrationException;
use App\Http\Controllers\Controller;
use App\Models\DomainTld;
use App\Models\WhmPackage;
use App\Services\DomainTldImporter;
use App\Services\FreeNetlyClient;
use App\Services\PolarClient;
use App\Services\NameSiloClient;
use App\Support\Activity;
use App\Support\InboundEmail;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class IntegrationController extends Controller
{
    public function index(FreeNetlyClient $freenetly, NameSiloClient $namesilo, PolarClient $polar): View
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
                    $panel['message'] .= ' WHM is not available on this server, so the app uses the FreeNetly panel API. You can clear the WHM username and WHM password.';
                }
            } catch (IntegrationException $exception) {
                $panel['ok'] = false;
                $panel['message'] = $exception->getMessage();
            }
        } else {
            $panel['message'] = 'Add the panel URL, WHM username and the WHM password or API token below to connect.';
        }

        $tldCount = 0;
        $tldImportedAt = null;

        try {
            if (Schema::hasTable('domain_tlds')) {
                $tldCount = DomainTld::count();
                $latest = DomainTld::max('imported_at');
                $tldImportedAt = $latest ? Carbon::parse($latest)->format('M j, Y H:i') : null;
            }
        } catch (Throwable) {
            // Import table is not ready yet.
        }

        $registrar = [
            'configured' => $namesilo->configured(),
            'environment' => $namesilo->environment(),
            'base_url' => $namesilo->baseUrl(),
            'has_key' => $namesilo->apiKey() !== '',
            'nameservers' => $namesilo->nameservers(),
            'tld_count' => $tldCount,
            'tld_imported_at' => $tldImportedAt,
            'message' => $namesilo->configured()
                ? 'Ready to sell domains through NameSilo.'
                : 'Add the API key below to sell domains through NameSilo.',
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

        $billingApi = [
            'base_url' => url('/api/v1/billing'),
            'has_key' => trim((string) config('billing.api_key')) !== '',
        ];

        return view('admin.integrations.index', [
            'panel' => $panel,
            'accounts' => $accounts,
            'packages' => WhmPackage::orderBy('name')->get(),
            'registrar' => $registrar,
            'polar' => $polarInfo,
            'inbound' => $inboundInfo,
            'billingApi' => $billingApi,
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

    public function updateNameSilo(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'api_key' => ['nullable', 'string', 'max:500'],
            'environment' => ['required', 'in:sandbox,live'],
            'ns1' => ['nullable', 'string', 'max:255'],
            'ns2' => ['nullable', 'string', 'max:255'],
        ]);

        if (trim((string) ($data['api_key'] ?? '')) !== '') {
            Settings::set('namesilo_api_key', (string) $data['api_key']);
        }

        Settings::set('namesilo_env', (string) $data['environment']);
        Settings::set('namesilo_ns1', (string) ($data['ns1'] ?? ''));
        Settings::set('namesilo_ns2', (string) ($data['ns2'] ?? ''));

        Activity::log('integration.namesilo', 'Saved NameSilo details ('.$data['environment'].').');

        return back()->with('status', 'NameSilo details saved.');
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
                $message .= ' WHM is not available on this server, so the app uses the FreeNetly panel API. You can clear the WHM username and WHM password.';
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
            'reply_domain.regex' => 'Use a domain name like replies.freenetly.com.',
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

    public function generateBillingKey(): RedirectResponse
    {
        $plain = 'fnb_'.Str::random(48);

        Settings::set('billing_api_key', $plain);
        config(['billing.api_key' => $plain]);
        Activity::log('integration.billing_api', 'New shared billing API key created.');

        return back()
            ->with('status', 'New shared billing API key created. Copy it now. It is not shown again.')
            ->with('new_billing_key', $plain);
    }

    public function importTlds(NameSiloClient $namesilo, DomainTldImporter $importer): RedirectResponse
    {
        if (! $namesilo->configured()) {
            return back()->with('error', 'Add the NameSilo API key first.');
        }

        try {
            $result = $importer->import($namesilo);
        } catch (IntegrationException $exception) {
            return back()->with('error', 'TLD import failed. '.$exception->getMessage());
        }

        Activity::log(
            'domains.imported',
            'Imported '.$result['imported'].' domain extension(s) from NameSilo with Polar fees and profit added.',
        );

        return back()->with('status', 'Imported '.$result['imported'].' domain extension(s) from NameSilo. Prices include Polar fees and $'.number_format((float) config('domains.profit', 1.00), 2).' profit. Homepage highlights are updated.');
    }

    public function testRegistrar(NameSiloClient $namesilo): RedirectResponse
    {
        try {
            $sample = $namesilo->testConnection();
            $status = reset($sample) ?: 'no answer';

            return back()->with('status', 'NameSilo connection works ('.$namesilo->environment().'). Test lookup answered: '.$status.'.');
        } catch (IntegrationException $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\IntegrationException;
use App\Http\Controllers\Controller;
use App\Services\FreeNetlyClient;
use App\Services\ResellerClubClient;
use App\Support\Activity;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IntegrationController extends Controller
{
    public function index(FreeNetlyClient $freenetly, ResellerClubClient $resellerclub): View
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

        return view('admin.integrations.index', [
            'panel' => $panel,
            'accounts' => $accounts,
            'registrar' => $registrar,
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

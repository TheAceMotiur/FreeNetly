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
            'has_token' => $freenetly->token() !== '',
            'ok' => null,
            'message' => null,
        ];
        $accounts = [];

        if ($panel['configured']) {
            try {
                $accounts = $freenetly->accounts();
                $panel['ok'] = true;
                $panel['message'] = count($accounts).' account(s) loaded from FreeNetly.';
            } catch (IntegrationException $exception) {
                $panel['ok'] = false;
                $panel['message'] = $exception->getMessage();
            }
        } else {
            $panel['message'] = 'Add the panel URL and API token below to connect.';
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
            'token' => ['nullable', 'string', 'max:500'],
        ]);

        Settings::set('freenetly_url', rtrim(trim((string) ($data['url'] ?? '')), '/'));

        if (trim((string) ($data['token'] ?? '')) !== '') {
            Settings::set('freenetly_token', (string) $data['token']);
        }

        Activity::log('integration.freenetly', 'Saved FreeNetly panel details.');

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

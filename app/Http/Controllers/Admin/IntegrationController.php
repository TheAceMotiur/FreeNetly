<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\IntegrationException;
use App\Http\Controllers\Controller;
use App\Services\FreeNetlyClient;
use App\Services\ResellerClubClient;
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
            $panel['message'] = 'Set FREENETLY_URL and FREENETLY_TOKEN in .env to connect. Use an admin API token with read and write access.';
        }

        $registrar = [
            'configured' => $resellerclub->configured(),
            'environment' => $resellerclub->environment(),
            'base_url' => $resellerclub->baseUrl(),
            'reseller_id' => $resellerclub->resellerId(),
            'nameservers' => $resellerclub->nameservers(),
            'message' => $resellerclub->configured()
                ? 'Set RESELLERCLUB_RESELLER_ID and RESELLERCLUB_API_KEY in .env.'
                : 'Set RESELLERCLUB_RESELLER_ID and RESELLERCLUB_API_KEY in .env to sell domains through ResellerClub.',
        ];

        return view('admin.integrations.index', [
            'panel' => $panel,
            'accounts' => $accounts,
            'registrar' => $registrar,
        ]);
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

<?php

namespace App\Http\Controllers;

use App\Exceptions\IntegrationException;
use App\Models\HostingAccount;
use App\Services\FreeNetlyClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HostingLoginController extends Controller
{
    public function __invoke(Request $request, HostingAccount $account, string $service): RedirectResponse
    {
        if (! in_array($service, ['cpanel', 'webmail'], true)) {
            abort(404);
        }

        if ((int) $account->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        if ($account->isSuspended()) {
            return back()->with('error', 'This hosting service is suspended. Open a support ticket for help.');
        }

        $client = FreeNetlyClient::forAccount($account);

        if (! $client->configured()) {
            return back()->with('error', 'Auto login is not available now. Please contact support.');
        }

        try {
            $login = $client->loginUrl($account->username ?: $account->remote_id, $service, $account->remote_id);
        } catch (IntegrationException $exception) {
            return back()->with('error', 'Auto login failed. '.$exception->getMessage());
        }

        return redirect()->away($login['url']);
    }
}

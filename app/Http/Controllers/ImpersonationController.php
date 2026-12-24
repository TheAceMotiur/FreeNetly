<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\PanelPorts;
use App\Support\PanelSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * An admin can sign in as a hosting account to see the panel as the owner
 * sees it. The admin stays in the session and can return at any time.
 *
 * The admin panel and the user panel have separate sessions. When the admin
 * starts an impersonation on the admin port, a one-time token hands the
 * account login to the user port. The admin session stays on the admin port.
 */
class ImpersonationController extends Controller
{
    public function start(Request $request, User $account): RedirectResponse
    {
        $admin = $request->user();

        abort_unless($admin?->isAdmin(), 403);
        abort_if($account->isAdmin() || $account->is($admin), 403);
        abort_if($account->isSuspended(), 403, 'A suspended account cannot be opened.');

        Audit::log('account.impersonate', 'Signed in as account '.($account->domain ?: $account->email));

        if (config('panel.enforce_ports') && PanelPorts::isAdminPort($request)) {
            $token = Str::random(64);

            Cache::put('impersonate:'.$token, [
                'admin' => $admin->id,
                'account' => $account->id,
            ], now()->addMinute());

            return redirect()->away(PanelPorts::userUrl($request, '/impersonate/handoff?token='.$token));
        }

        $request->session()->put('impersonate_id', $admin->id);
        Auth::login($account);
        $request->session()->regenerate();
        PanelSession::syncPassword($request, $account);
        $request->session()->put('panel_last_seen', now()->timestamp);

        return redirect()->route('dashboard')
            ->with('status', 'You are signed in as '.($account->domain ?: $account->email).'. Use Leave to return to the admin panel.');
    }

    /**
     * Open the account on the user port with the one-time token from start().
     */
    public function handoff(Request $request): RedirectResponse
    {
        $token = (string) $request->query('token', '');
        $data = $token !== '' ? Cache::pull('impersonate:'.$token) : null;

        if (! is_array($data)) {
            return redirect()->route('login')
                ->with('error', 'This sign-in link is no longer valid. Open the Accounts page on the admin panel and try again.');
        }

        $admin = User::find($data['admin'] ?? null);
        $account = User::find($data['account'] ?? null);

        if ($admin === null || $account === null
            || ! $admin->isAdmin() || $admin->isSuspended()
            || $account->isAdmin() || $account->isSuspended()) {
            return redirect()->route('login')
                ->with('error', 'The account or the admin login is no longer valid.');
        }

        if (Auth::check()) {
            Auth::logout();
        }

        $request->session()->invalidate();
        Auth::login($account);
        $request->session()->regenerate();
        $request->session()->put('impersonate_id', $admin->id);
        PanelSession::syncPassword($request, $account);
        $request->session()->put('panel_last_seen', now()->timestamp);

        return redirect()->route('dashboard')
            ->with('status', 'You are signed in as '.($account->domain ?: $account->email).'. Use Leave to return to the admin panel.');
    }

    public function leave(Request $request): RedirectResponse
    {
        $adminId = $request->session()->get('impersonate_id');

        if ($adminId === null) {
            return redirect()->route('dashboard');
        }

        $admin = User::find($adminId);
        $request->session()->forget('impersonate_id');

        if ($admin === null || ! $admin->isAdmin() || $admin->isSuspended()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'The admin login of this impersonation session is no longer valid.');
        }

        Audit::log('account.impersonate.leave', 'Left impersonation and returned to the admin account');

        if (config('panel.enforce_ports') && PanelPorts::isUserPort($request)) {
            // The admin session stays on the admin port. End only the account
            // session on the user port.
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->away(PanelPorts::adminUrl($request, '/accounts'));
        }

        Auth::login($admin);
        $request->session()->regenerate();
        PanelSession::syncPassword($request, $admin);
        $request->session()->put('panel_last_seen', now()->timestamp);

        return redirect()->route('accounts.index');
    }
}

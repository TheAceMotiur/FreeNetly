<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\PanelPorts;
use App\Support\PanelSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * An admin can sign in as a hosting account to see the panel as the owner
 * sees it. The admin stays in the session and can return at any time.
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

        $request->session()->put('impersonate_id', $admin->id);
        Auth::login($account);
        $request->session()->regenerate();
        PanelSession::syncPassword($request, $account);
        $request->session()->put('panel_last_seen', now()->timestamp);

        if (config('panel.enforce_ports') && PanelPorts::isAdminPort($request)) {
            return redirect()->away(PanelPorts::userUrl($request, '/'));
        }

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

        Auth::login($admin);
        $request->session()->regenerate();
        PanelSession::syncPassword($request, $admin);
        $request->session()->put('panel_last_seen', now()->timestamp);

        Audit::log('account.impersonate.leave', 'Left impersonation and returned to the admin account');

        if (config('panel.enforce_ports') && PanelPorts::isUserPort($request)) {
            return redirect()->away(PanelPorts::adminUrl($request, '/accounts'));
        }

        return redirect()->route('accounts.index');
    }
}

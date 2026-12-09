<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationController extends Controller
{
    /**
     * Return the administrator to their own account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $id = $request->session()->get('impersonator_id');
        $admin = is_int($id) || is_string($id) ? User::query()->find($id) : null;

        if (! $admin instanceof User || ! $admin->isAdmin()) {
            $request->session()->forget('impersonator_id');

            return to_route('dashboard')->with('error', 'No administrator session to return to.');
        }

        $acting = $request->user();

        ActivityLog::record(
            'auth.impersonation_stopped',
            $admin->email.' stopped working as '.($acting?->email ?? 'an account').'.',
            $acting,
            [],
            $admin->email,
            $admin->id,
        );

        $request->session()->forget('impersonator_id');
        Auth::guard('web')->login($admin);
        $request->session()->regenerate();

        return to_route('admin.users.index')->with('success', 'You are back in your own account.');
    }
}

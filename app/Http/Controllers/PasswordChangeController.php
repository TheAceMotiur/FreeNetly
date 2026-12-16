<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Support\PanelSession;
use App\Support\Passwords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PasswordChangeController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if ($request->user()?->isSystemUser()) {
            return redirect()->route('dashboard')
                ->with('error', 'Your login uses the server password. Change it on the server with passwd.');
        }

        return view('auth.change-password', [
            'required' => (bool) $request->user()?->must_change_password,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->isSystemUser()) {
            return redirect()->route('dashboard')
                ->with('error', 'Your login uses the server password. Change it on the server with passwd.');
        }

        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => [...Passwords::rules(), 'confirmed', 'different:current_password'],
        ]);

        $user->forceFill([
            'password' => $data['password'],
            'must_change_password' => false,
            'password_changed_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();

        // Other sessions store the old password hash and end on the next click.
        PanelSession::syncPassword($request, $user);

        Audit::log('auth.password_change', 'Changed the password of '.$user->email);

        return redirect()->route('dashboard')
            ->with('status', 'Your password is changed.');
    }
}

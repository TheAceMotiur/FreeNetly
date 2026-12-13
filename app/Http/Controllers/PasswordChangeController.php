<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Support\Passwords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PasswordChangeController extends Controller
{
    public function show(): View
    {
        return view('auth.change-password', [
            'required' => (bool) request()->user()?->must_change_password,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => [...Passwords::rules(), 'confirmed', 'different:current_password'],
        ]);

        $user = $request->user();

        $user->forceFill([
            'password' => $data['password'],
            'must_change_password' => false,
            'password_changed_at' => now(),
        ])->save();

        Audit::log('auth.password_change', 'Changed the password of '.$user->email);

        return redirect()->route('dashboard')
            ->with('status', 'Your password is changed.');
    }
}

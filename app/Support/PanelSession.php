<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Keep the current session in step with the signed-in user, so the
 * AuthenticateSession middleware does not end it after a switch.
 */
class PanelSession
{
    public static function syncPassword(Request $request, User $user): void
    {
        $guard = Auth::guard();
        $hash = $user->getAuthPassword();

        if (method_exists($guard, 'hashPasswordForCookie')) {
            $hash = $guard->hashPasswordForCookie($hash);
        }

        $request->session()->put('password_hash_'.Auth::getDefaultDriver(), $hash);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\PanelMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A person who forgot a password asks for a link by e-mail. The reply is the
 * same for every address, so the page cannot be used to find accounts.
 */
class PasswordResetController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/ForgotPassword');
    }

    public function store(Request $request, PanelMailer $mailer): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
        ]);

        $email = strtolower(trim((string) $data['email']));
        $user = User::query()->where('email', $email)->first();

        if ($user instanceof User && ! $user->isSuspended()) {
            $link = URL::temporarySignedRoute('password.setup', now()->addHour(), ['user' => $user->id]);
            $sent = $mailer->passwordLink($user, $link);

            ActivityLog::record(
                'auth.password_link',
                'A password link was sent to '.$user->email.'.',
                $user,
                ['sent' => $sent],
                $user->email,
                $user->id,
            );
        }

        return to_route('login')->with(
            'success',
            'If this address has an account, a link to choose a new password is on its way.',
        );
    }
}

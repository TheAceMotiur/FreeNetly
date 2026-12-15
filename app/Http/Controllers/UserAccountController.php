<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\UsageSnapshot;
use App\Services\AccountUsage;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserAccountController extends Controller
{
    public function show(Request $request, AccountUsage $usage): View
    {
        $user = $request->user();

        return view('account.show', [
            'user' => $user,
            'package' => $user->package,
            'usage' => $usage->summary($user),
            'history' => UsageSnapshot::where('user_id', $user->id)->orderByDesc('day')->limit(30)->get(),
        ]);
    }

    /**
     * The user changes the own name or e-mail. The password proves it is
     * the owner at the keyboard.
     */
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->isSystemUser()) {
            return back()->with('error', 'This login uses a server user. Change the server account on the server.');
        }

        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['required', 'current_password'],
        ]);

        $user->update([
            'name' => $data['name'],
            'email' => $data['email'],
        ]);

        Audit::log('account.update', 'Changed the own name or e-mail');

        return back()->with('status', 'Your details are saved.');
    }

    public function activity(Request $request): View
    {
        return view('account.activity', [
            'entries' => ActivityLog::where('user_id', $request->user()->id)
                ->latest()
                ->paginate(50),
        ]);
    }
}

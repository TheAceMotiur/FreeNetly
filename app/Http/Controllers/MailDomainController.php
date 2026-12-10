<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\MailDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MailDomainController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $user = $this->currentUser($request);

        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253'],
            'catch_all' => ['nullable', 'string', 'email', 'max:254'],
        ]);

        $domain = MailDomain::query()->updateOrCreate(
            ['user_id' => $user->id, 'domain' => strtolower((string) $data['domain'])],
            ['catch_all' => $data['catch_all'] === null || $data['catch_all'] === '' ? null : strtolower((string) $data['catch_all'])],
        );

        ActivityLog::record(
            'mail.catch_all',
            'The catch-all of '.$domain->domain.' was set to '.($domain->catch_all ?? 'off').'.',
            null,
            ['domain' => $domain->domain],
            $user->email,
            $user->id,
        );

        return back()->with('success', 'Catch-all saved. Apply the mail maps to write it on the host.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\MailAccount;
use App\Services\MailOps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Rules around mailboxes: catch-all, quota enforcement and a daily send cap.
 */
class MailRuleController extends Controller
{
    public function __construct(private readonly MailOps $mail) {}

    public function catchAll(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:190'],
            'email' => ['nullable', 'email', 'max:190'],
        ]);

        try {
            $account = $this->mail->setCatchAll($this->currentUser($request), (string) $data['domain'], $data['email'] ?? null);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', $account === null
            ? 'Catch-all is off for this domain.'
            : $account->email.' now takes the mail for unknown names.');
    }

    public function sendLimit(Request $request, MailAccount $mailAccount): RedirectResponse
    {
        abort_unless($mailAccount->isVisibleTo($this->currentUser($request)), 403);

        $data = $request->validate([
            'daily_send_limit' => ['nullable', 'integer', 'between:1,100000'],
        ]);

        $this->mail->setDailySendLimit($mailAccount, $data['daily_send_limit'] === null ? null : (int) $data['daily_send_limit']);

        return back()->with('success', 'The send limit was saved.');
    }

    public function enforce(Request $request): RedirectResponse
    {
        $result = $this->mail->enforceQuotas();

        return back()->with('success', $result['suspended'].' mailbox(es) stopped at their quota.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\MailAccount;
use App\Services\MailOps;
use App\Services\Webmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Mailbox size, queue and delivery log. The webmail hand-off is a signed link.
 */
class MailOpsController extends Controller
{
    public function __construct(
        private readonly MailOps $ops,
        private readonly Webmail $webmail,
    ) {}

    public function refresh(Request $request): RedirectResponse
    {
        $result = $this->ops->refresh($this->currentUser($request));

        return back()->with('success', $result['checked'].' mailbox(es) checked, '.$result['warned'].' warning(s) sent.');
    }

    public function queue(): JsonResponse
    {
        return response()->json($this->ops->queue());
    }

    public function log(Request $request, MailAccount $mailAccount): JsonResponse
    {
        abort_unless($mailAccount->isVisibleTo($this->currentUser($request)), 403);

        return response()->json(['lines' => $this->ops->log($mailAccount)]);
    }

    public function webmail(Request $request, MailAccount $mailAccount): RedirectResponse
    {
        abort_unless($mailAccount->isVisibleTo($this->currentUser($request)), 403);

        $url = $this->webmail->ssoUrl($mailAccount, $this->currentUser($request));

        return redirect()->away($url);
    }
}

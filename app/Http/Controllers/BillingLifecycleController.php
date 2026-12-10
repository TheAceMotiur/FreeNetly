<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\Billing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The actions a client can do without a ticket: renew an open invoice, set the
 * account to close, or keep it open.
 */
class BillingLifecycleController extends Controller
{
    public function __construct(private readonly Billing $billing) {}

    public function renew(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->user_id === $this->currentUser($request)->id || $this->currentUser($request)->isAdmin(), 403);

        try {
            $this->billing->renew($invoice);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Invoice '.$invoice->number.' is open again for 30 days.');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);

        $this->billing->cancel($this->currentUser($request), $data['reason'] ?? null);

        return back()->with('success', 'The account will close in 30 days. You can resume it at any time.');
    }

    public function resume(Request $request): RedirectResponse
    {
        $this->billing->resume($this->currentUser($request));

        return back()->with('success', 'The account stays open.');
    }
}

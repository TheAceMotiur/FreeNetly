<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Customer refund and cancel requests. Staff approve or decline them in the
 * admin panel (Admin → Refund requests).
 */
class RefundController extends Controller
{
    /**
     * Ask for a refund on a paid invoice, inside the 30 day money-back window.
     */
    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'reason.required' => 'Tell us why you ask for a refund.',
        ]);

        if ($invoice->status !== 'paid' || $invoice->paid_at === null) {
            return back()->with('error', 'Only paid invoices can be refunded.');
        }

        if ($invoice->credit_note_number) {
            return back()->with('error', 'This invoice is already credited.');
        }

        if ($invoice->paid_at->lt(now()->subDays(30))) {
            return back()->with('error', 'The 30 day money-back window for this invoice is over. Open a support ticket and we will look at your case.');
        }

        $open = RefundRequest::where('invoice_id', $invoice->id)
            ->where('type', 'refund')
            ->whereIn('status', ['pending', 'approved'])
            ->exists();

        if ($open) {
            return back()->with('status', 'A refund request for invoice '.$invoice->number.' already exists. We will reply soon.');
        }

        $refund = RefundRequest::create([
            'user_id' => $request->user()->id,
            'invoice_id' => $invoice->id,
            'type' => 'refund',
            'reason' => trim($data['reason']),
            'status' => 'pending',
            'amount' => $invoice->amount,
        ]);

        Activity::log('refund.requested', 'Refund requested for invoice '.$invoice->number.'.', [
            'refund_request_id' => $refund->id,
            'invoice_id' => $invoice->id,
        ]);

        return back()->with('status', 'Your refund request for invoice '.$invoice->number.' is sent. Our team will reply by email.');
    }

    /**
     * Ask to cancel an active service. The service stays active until staff approve.
     */
    public function cancelService(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'reason.required' => 'Tell us why you want to cancel this service.',
        ]);

        if (! in_array($order->type, ['hosting', 'domain'], true) || ! empty($order->meta['renewal'])) {
            return back()->with('error', 'Only active hosting services and domains can be cancelled here.');
        }

        if ($order->status !== 'active') {
            return back()->with('error', 'This service is not active.');
        }

        $open = RefundRequest::where('order_id', $order->id)
            ->where('type', 'cancel')
            ->whereIn('status', ['pending', 'approved'])
            ->exists();

        if ($open) {
            return back()->with('status', 'A cancel request for this service already exists. We will reply soon.');
        }

        $refund = RefundRequest::create([
            'user_id' => $request->user()->id,
            'order_id' => $order->id,
            'invoice_id' => $order->invoice_id,
            'type' => 'cancel',
            'reason' => trim($data['reason']),
            'status' => 'pending',
        ]);

        Activity::log('cancel.requested', 'Cancellation requested for order #'.$order->id.' ('.$order->item_name.').', [
            'refund_request_id' => $refund->id,
            'order_id' => $order->id,
        ]);

        return back()->with('status', 'Your cancel request for '.$order->item_name.' is sent. The service stays active until our team approves it.');
    }

    /**
     * Take back a request that staff have not handled yet.
     */
    public function withdraw(Request $request, RefundRequest $refundRequest): RedirectResponse
    {
        abort_unless($refundRequest->user_id === $request->user()->id, 403);

        if (! $refundRequest->isPending()) {
            return back()->with('error', 'This request is already '.$refundRequest->status.'.');
        }

        $refundRequest->update(['status' => 'withdrawn']);

        return back()->with('status', 'Your request #'.$refundRequest->id.' is withdrawn.');
    }
}

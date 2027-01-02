<?php

namespace App\Services;

use App\Exceptions\IntegrationException;
use App\Models\Domain;
use App\Models\HostingAccount;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Models\User;
use App\Support\Activity;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Approves or declines customer refund and cancel requests. A refund goes back
 * through Polar when the invoice was paid with Polar, and always leaves a
 * credit note on the invoice.
 */
class RefundService
{
    public function __construct(
        private PolarClient $polar,
        private FreeNetlyClient $freenetly,
    ) {}

    /**
     * @return array{status: string, message: string}
     *
     * @throws IntegrationException when Polar refuses the refund
     */
    public function approve(RefundRequest $request, User $staff, ?string $note = null): array
    {
        $request->load(['invoice', 'order', 'user']);

        if (! $request->isPending()) {
            return ['status' => 'error', 'message' => 'This request is already '.$request->status.'.'];
        }

        if ($request->type === 'refund') {
            return $this->approveRefund($request, $staff, $note);
        }

        return $this->approveCancel($request, $staff, $note);
    }

    public function decline(RefundRequest $request, User $staff, ?string $note = null): array
    {
        if (! $request->isPending()) {
            return ['status' => 'error', 'message' => 'This request is already '.$request->status.'.'];
        }

        $request->update([
            'status' => 'declined',
            'admin_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            'processed_by' => $staff->id,
            'processed_at' => now(),
        ]);

        Activity::log('refund.declined', 'Declined the '.($request->type === 'cancel' ? 'cancel' : 'refund').' request #'.$request->id.' from '.($request->user->name ?? 'a customer').'.', [
            'refund_request_id' => $request->id,
        ], [
            'status' => ['old' => 'pending', 'new' => 'declined'],
        ]);

        Notifier::refundUpdate($request->fresh(['user', 'invoice', 'order']));

        return ['status' => 'status', 'message' => 'Request #'.$request->id.' is declined. The customer was notified.'];
    }

    /**
     * @return array{status: string, message: string}
     */
    private function approveRefund(RefundRequest $request, User $staff, ?string $note): array
    {
        $invoice = $request->invoice;

        if (! $invoice) {
            return ['status' => 'error', 'message' => 'The invoice for this request is missing.'];
        }

        if ($invoice->status !== 'paid') {
            return ['status' => 'error', 'message' => 'Invoice '.$invoice->number.' is not paid, so there is nothing to refund.'];
        }

        $amount = round((float) ($request->amount ?? $invoice->amount), 2);

        if ($amount <= 0) {
            return ['status' => 'error', 'message' => 'This invoice has no paid amount to refund.'];
        }

        $reference = 'Manual refund';
        $polarOrderId = (string) ($invoice->payment_reference ?? '');

        if ($invoice->payment_method === 'polar' && $polarOrderId !== '') {
            try {
                $refund = $this->polar->refundOrder($polarOrderId, (int) round($amount * 100), 'satisfaction_guarantee', $note);
            } catch (IntegrationException $exception) {
                return ['status' => 'error', 'message' => 'Polar did not accept the refund: '.$exception->getMessage().' The request stays pending.'];
            }

            $refundId = is_string($refund['id'] ?? null) ? $refund['id'] : null;
            $reference = $refundId ? 'Polar refund '.$refundId : 'Polar refund';
        }

        $notes = [];

        DB::transaction(function () use ($request, $invoice, $amount, $reference, $staff, $note, &$notes) {
            $fresh = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $creditNote = $fresh->credit_note_number ?: 'CN-'.now()->format('Ym').'-'.str_pad((string) $fresh->id, 4, '0', STR_PAD_LEFT);

            $fresh->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'credit_note_number' => $creditNote,
                'credited_at' => $fresh->credited_at ?? now(),
            ]);

            // Refunded services do not stay active for free.
            foreach ($fresh->orders()->get() as $order) {
                if ($order->status === 'cancelled') {
                    continue;
                }

                if ($order->type === 'hosting') {
                    $notes[] = $this->cancelHostingOrder($order, 'Refunded invoice '.$fresh->number);
                } elseif ($order->type === 'domain' && $order->status === 'pending') {
                    Domain::where('order_id', $order->id)->where('status', 'pending')->delete();
                    $order->update(['status' => 'cancelled']);
                } elseif ($order->type === 'addon') {
                    $order->update(['status' => 'cancelled']);
                } elseif ($order->type === 'domain') {
                    // A registered domain stays registered with the customer.
                    $notes[] = 'Domain '.$order->domain.' stays registered with the customer.';
                }
            }

            $request->update([
                'status' => 'approved',
                'amount' => $amount,
                'refund_reference' => $reference,
                'admin_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'processed_by' => $staff->id,
                'processed_at' => now(),
            ]);
        });

        Activity::log('refund.approved', 'Refunded $'.number_format($amount, 2).' on invoice '.$invoice->number.' ('.$reference.').', [
            'refund_request_id' => $request->id,
            'invoice_id' => $invoice->id,
            'amount' => $amount,
            'reference' => $reference,
        ], [
            'status' => ['old' => 'pending', 'new' => 'approved'],
        ]);

        Notifier::refundUpdate($request->fresh(['user', 'invoice', 'order']));

        $message = 'Refunded $'.number_format($amount, 2).' for invoice '.$invoice->number.'. Reference: '.$reference.'. Credit note is on the invoice.';

        if ($notes !== []) {
            $message .= ' '.implode(' ', array_unique($notes));
        }

        return ['status' => 'status', 'message' => $message];
    }

    /**
     * @return array{status: string, message: string}
     */
    private function approveCancel(RefundRequest $request, User $staff, ?string $note): array
    {
        $order = $request->order;

        if (! $order) {
            return ['status' => 'error', 'message' => 'The order for this request is missing.'];
        }

        if ($order->status === 'cancelled') {
            return ['status' => 'error', 'message' => 'This service is already cancelled.'];
        }

        $noteText = null;

        DB::transaction(function () use ($request, $order, $staff, $note, &$noteText) {
            $noteText = $order->type === 'hosting'
                ? $this->cancelHostingOrder($order, 'Service cancelled on customer request')
                : $this->cancelOtherOrder($order);

            $request->update([
                'status' => 'approved',
                'admin_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'processed_by' => $staff->id,
                'processed_at' => now(),
            ]);
        });

        Activity::log('order.cancelled', 'Cancelled order #'.$order->id.' ('.$order->item_name.') on customer request.', [
            'refund_request_id' => $request->id,
            'order_id' => $order->id,
        ], [
            'status' => ['old' => $order->status, 'new' => 'cancelled'],
        ]);

        Notifier::refundUpdate($request->fresh(['user', 'invoice', 'order']));

        return ['status' => 'status', 'message' => 'Request #'.$request->id.' approved. '.$noteText];
    }

    /**
     * Cancel a hosting order and suspend the matching hosting account.
     */
    private function cancelHostingOrder(Order $order, string $reason): string
    {
        $account = HostingAccount::where('user_id', $order->user_id)
            ->where('domain', $order->domain)
            ->first();

        $message = 'Order #'.$order->id.' is cancelled.';

        if ($account) {
            $client = FreeNetlyClient::forAccount($account);

            if ($client->configured() && $account->remote_id && $account->status !== 'suspended') {
                try {
                    $client->suspendAccount($account->remote_id);
                    $message = 'Order #'.$order->id.' is cancelled and the hosting account is suspended.';
                } catch (Throwable $exception) {
                    report($exception);
                    $message = 'Order #'.$order->id.' is cancelled. The hosting account could not be suspended at the panel; suspend it by hand.';
                }
            } else {
                $message = 'Order #'.$order->id.' is cancelled.';
            }

            $account->update([
                'status' => 'suspended',
                'suspended_at' => $account->suspended_at ?? now(),
                'suspend_reason' => $account->suspend_reason ?: $reason,
            ]);
        }

        $order->update(['status' => 'cancelled']);

        return $message;
    }

    private function cancelOtherOrder(Order $order): string
    {
        if ($order->type === 'domain' && $order->status === 'pending') {
            Domain::where('order_id', $order->id)->where('status', 'pending')->delete();
            $order->update(['status' => 'cancelled']);

            return 'The domain reservation is released.';
        }

        $order->update(['status' => 'cancelled']);

        if ($order->type === 'domain') {
            return 'The domain order is cancelled. The domain stays registered until its expiry date.';
        }

        return 'Order #'.$order->id.' is cancelled.';
    }
}

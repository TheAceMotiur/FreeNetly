<?php

namespace App\Support;

use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\InvoicePayment;
use App\Services\PolarClient;
use Illuminate\Support\Str;
use Throwable;

/**
 * Handles Polar subscription events: stores the subscription on the hosting
 * order, records each paid monthly charge as a paid renewal invoice, and
 * applies the renewal so the service gets another month.
 */
class SubscriptionBilling
{
    /**
     * The plan behind a hosting order, or null.
     */
    public static function planFor(Order $order): ?HostingPlan
    {
        return $order->hosting_plan_id ? HostingPlan::find($order->hosting_plan_id) : null;
    }

    /**
     * Handle a paid Polar order that belongs to an auto-renew checkout.
     *
     * @param  array<string, mixed>  $data
     */
    public static function handlePaid(array $data): bool
    {
        $meta = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];

        if (($meta['purpose'] ?? '') !== 'subscription') {
            return false;
        }

        $order = Order::find((int) ($meta['order_id'] ?? 0));

        if (! $order) {
            return false;
        }

        $subscriptionId = is_string($data['subscription_id'] ?? null) ? $data['subscription_id'] : null;

        $update = ['auto_renew' => true];

        if ($subscriptionId && $subscriptionId !== '') {
            $update['polar_subscription_id'] = $subscriptionId;
        }

        $orderMeta = $order->meta ?? [];
        $orderMeta['subscription_status'] = 'active';
        $update['meta'] = $orderMeta;
        $order->update($update);

        try {
            self::recordMonthlyCharge($order, $data);
        } catch (Throwable $exception) {
            report($exception);
            Notifier::adminAlert('subscription', 'A subscription payment for order #'.$order->id.' could not be applied: '.$exception->getMessage());
        }

        return true;
    }

    /**
     * Store or update the subscription state from subscription.* webhooks.
     *
     * @param  array<string, mixed>  $data
     */
    public static function handleSubscription(array $data): bool
    {
        $meta = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];
        $subscriptionId = is_string($data['id'] ?? null) ? $data['id'] : '';
        $order = null;

        if (! empty($meta['order_id'])) {
            $order = Order::find((int) $meta['order_id']);
        }

        if (! $order && $subscriptionId !== '') {
            $order = Order::where('polar_subscription_id', $subscriptionId)->first();
        }

        if (! $order) {
            return false;
        }

        $status = strtolower((string) ($data['status'] ?? 'active'));
        $active = in_array($status, ['active', 'trialing', 'past_due'], true);
        $orderMeta = $order->meta ?? [];
        $orderMeta['subscription_status'] = $status;

        $update = [
            'auto_renew' => $active,
            'meta' => $orderMeta,
        ];

        if ($subscriptionId !== '') {
            $update['polar_subscription_id'] = $subscriptionId;
        }

        $order->update($update);

        if ($status === 'past_due') {
            Notifier::adminAlert('subscription-past-due', 'The auto-renew payment for order #'.$order->id.' ('.$order->item_name.') failed at Polar. The customer needs a new payment method.');
        }

        return true;
    }

    /**
     * A monthly charge was paid: create a paid renewal invoice for history,
     * then apply the renewal so renews_at moves one month forward.
     *
     * @param  array<string, mixed>  $data
     */
    private static function recordMonthlyCharge(Order $order, array $data): void
    {
        $plan = self::planFor($order);
        $amount = (float) ($plan?->price ?? $order->amount);

        if ($amount <= 0) {
            return;
        }

        $tax = Tax::on($amount);
        $reference = is_string($data['id'] ?? null) ? $data['id'] : null;

        // The webhook may repeat. One paid monthly charge per Polar order id.
        if ($reference && Invoice::where('payment_reference', $reference)->where('status', 'paid')->exists()) {
            return;
        }

        $invoice = Invoice::create([
            'user_id' => $order->user_id,
            'number' => 'TMP-'.Str::uuid(),
            'amount' => round($amount + $tax, 2),
            'discount' => 0,
            'tax_rate' => Tax::rate(),
            'tax_amount' => $tax,
            'tax_label' => Tax::label(),
            'status' => 'unpaid',
            'due_date' => now()->toDateString(),
            'notes' => 'Auto-renew payment for order #'.$order->id.'.',
        ]);

        $invoice->update([
            'number' => 'INV-'.now()->format('Ym').'-'.str_pad((string) $invoice->id, 4, '0', STR_PAD_LEFT),
        ]);

        $invoice->orders()->create([
            'user_id' => $order->user_id,
            'hosting_plan_id' => $order->hosting_plan_id,
            'type' => 'hosting',
            'item_name' => $order->item_name.' renewal',
            'domain' => $order->domain,
            'amount' => $amount,
            'status' => 'pending',
            'meta' => [
                'renewal' => true,
                'target_type' => 'hosting',
                'target_id' => $order->id,
                'billing' => 'monthly',
                'subscription' => true,
            ],
        ]);

        app(InvoicePayment::class)->markPaid($invoice, 'polar', $reference);
    }
}

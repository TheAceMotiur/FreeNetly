<?php

namespace App\Http\Controllers;

use App\Exceptions\IntegrationException;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\PolarClient;
use App\Support\Activity;
use App\Support\SubscriptionBilling;
use App\Support\Tax;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PlanChangeController extends Controller
{
    public function show(Request $request, Order $order): View
    {
        $this->authorizeOrder($request, $order);

        $current = SubscriptionBilling::planFor($order);
        $days = $this->remainingDays($order);
        $currentPrice = (float) ($current?->price ?? $order->amount);

        $options = HostingPlan::active()
            ->where('id', '!=', $order->hosting_plan_id)
            ->orderBy('price')
            ->orderBy('sort_order')
            ->get()
            ->map(function (HostingPlan $plan) use ($currentPrice, $days) {
                $diff = round((float) $plan->price - $currentPrice, 2);

                return [
                    'plan' => $plan,
                    'diff' => $diff,
                    'amount' => $diff > 0 ? round($diff * $days / 30, 2) : 0.0,
                ];
            })
            ->values();

        $meta = $order->meta ?? [];

        return view('hosting.change', [
            'order' => $order,
            'current' => $current,
            'days' => $days,
            'options' => $options,
            'upgrades' => $options->filter(fn (array $option) => $option['diff'] > 0)->values(),
            'downgrades' => $options->filter(fn (array $option) => $option['diff'] <= 0)->values(),
            'pendingPlanId' => isset($meta['pending_plan_id']) ? (int) $meta['pending_plan_id'] : null,
            'pendingPlanName' => $meta['pending_plan_name'] ?? null,
        ]);
    }

    public function apply(Request $request, Order $order, PolarClient $polar): RedirectResponse
    {
        $this->authorizeOrder($request, $order);

        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:hosting_plans,id'],
        ]);

        $plan = HostingPlan::where('is_active', true)->findOrFail($data['plan_id']);

        if ($plan->id === $order->hosting_plan_id) {
            return back()->with('error', 'This service already uses the '.$plan->name.' plan.');
        }

        $current = SubscriptionBilling::planFor($order);
        $currentName = $current?->name ?? 'Current plan';
        $diff = round((float) $plan->price - (float) ($current?->price ?? $order->amount), 2);

        if ($diff > 0) {
            // Upgrade: pay the price difference for the rest of the current month.
            $days = $this->remainingDays($order);
            $base = round($diff * $days / 30, 2);

            if ($base <= 0) {
                return back()->with('error', 'The plan change has no amount to pay right now.');
            }

            $tax = Tax::on($base);

            $invoice = Invoice::create([
                'user_id' => $order->user_id,
                'number' => 'TMP-'.Str::uuid(),
                'amount' => round($base + $tax, 2),
                'discount' => 0,
                'tax_rate' => Tax::rate(),
                'tax_amount' => $tax,
                'tax_label' => Tax::label(),
                'status' => 'unpaid',
                'due_date' => now()->addDays(7)->toDateString(),
                'notes' => 'Plan change for order #'.$order->id.': '.$currentName.' to '.$plan->name.'.',
            ]);

            $invoice->update([
                'number' => 'INV-'.now()->format('Ym').'-'.str_pad((string) $invoice->id, 4, '0', STR_PAD_LEFT),
            ]);

            $invoice->orders()->create([
                'user_id' => $order->user_id,
                'hosting_plan_id' => $plan->id,
                'type' => 'hosting',
                'item_name' => 'Plan change: '.$currentName.' to '.$plan->name.' ('.$days.' day'.($days === 1 ? '' : 's').')',
                'domain' => $order->domain,
                'amount' => $base,
                'status' => 'pending',
                'meta' => [
                    'plan_change' => true,
                    'target_type' => 'hosting',
                    'target_id' => $order->id,
                    'plan_id' => $plan->id,
                ],
            ]);

            $message = 'Pay invoice '.$invoice->number.' to switch to '.$plan->name.'. The new plan starts when the invoice is paid.';

            // Send the customer straight to Polar card checkout when it can pay.
            if ($polar->configured() && $polar->productIdFor($invoice) !== null) {
                try {
                    $url = $polar->createCheckoutUrl(
                        $invoice,
                        route('invoices.show', $invoice).'?checkout_id={CHECKOUT_ID}',
                        route('invoices.show', $invoice),
                    );

                    return redirect()->away($url);
                } catch (IntegrationException $exception) {
                    return redirect()->route('invoices.show', $invoice)
                        ->with('status', $message)
                        ->with('error', 'Polar could not start the card payment. '.$exception->getMessage().' Use the Pay with Polar button on the invoice to try again.');
                }
            }

            return redirect()->route('invoices.show', $invoice)->with('status', $message);
        }

        // Downgrade: switch at the next renewal. Nothing is charged today.
        $meta = $order->meta ?? [];

        if ((int) ($meta['pending_plan_id'] ?? 0) === $plan->id) {
            return back()->with('status', 'Your service already switches to '.$plan->name.' at the next renewal.');
        }

        $meta['pending_plan_id'] = $plan->id;
        $meta['pending_plan_name'] = $plan->name;
        $meta['pending_plan_at'] = now()->toIso8601String();
        $order->update(['meta' => $meta]);

        Activity::log('order.plan_pending', 'Order #'.$order->id.' will switch to plan '.$plan->name.' at the next renewal.', ['order_id' => $order->id]);

        return back()->with('status', 'Your service switches to '.$plan->name.' at the next renewal on '.($order->renews_at?->format('M j, Y') ?? 'the renewal date').'. There is no charge now. You can cancel this switch any time before the renewal.');
    }

    /**
     * Cancel a scheduled downgrade. The service stays on the current plan and
     * renews at the current price.
     */
    public function cancelPending(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);

        $meta = $order->meta ?? [];

        if (empty($meta['pending_plan_id'])) {
            return back()->with('status', 'There is no scheduled plan change to cancel.');
        }

        $name = (string) ($meta['pending_plan_name'] ?? 'the scheduled plan');
        unset($meta['pending_plan_id'], $meta['pending_plan_name'], $meta['pending_plan_at']);
        $order->update(['meta' => $meta]);

        Activity::log('order.plan_cancelled', 'Order #'.$order->id.': the scheduled switch to '.$name.' is cancelled.', ['order_id' => $order->id]);

        $current = SubscriptionBilling::planFor($order);

        return back()->with('status', 'The scheduled switch to '.$name.' is cancelled. Your service stays on the '.($current?->name ?? 'current').' plan.');
    }

    private function authorizeOrder(Request $request, Order $order): void
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        if ($order->type !== 'hosting' || $order->status !== 'active' || ! empty($order->meta['renewal'])) {
            abort(403, 'Only active hosting services can change plan.');
        }
    }

    private function remainingDays(Order $order): int
    {
        $end = $order->renews_at ?? now()->addMonth();
        $hours = now()->diffInHours($end, false);

        return max(1, min(30, (int) ceil(max(0, $hours) / 24)));
    }
}

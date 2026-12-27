<?php

namespace App\Http\Controllers;

use App\Exceptions\IntegrationException;
use App\Models\Order;
use App\Services\PolarClient;
use App\Support\Activity;
use App\Support\SubscriptionBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AutoRenewController extends Controller
{
    public function start(Request $request, Order $order, PolarClient $polar): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        if ($order->type !== 'hosting' || $order->status !== 'active' || ! empty($order->meta['renewal'])) {
            return back()->with('error', 'Only active hosting services can turn on auto-renew.');
        }

        if ($order->auto_renew) {
            return back()->with('status', 'Auto-renew is already on for '.$order->item_name.'.');
        }

        $plan = SubscriptionBilling::planFor($order);

        if (! $plan) {
            return back()->with('error', 'This service has no hosting plan linked.');
        }

        try {
            $url = $polar->createSubscriptionCheckoutUrl(
                $order,
                $plan,
                route('dashboard').'?auto_renew=1&checkout_id={CHECKOUT_ID}',
                route('dashboard'),
            );
        } catch (IntegrationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->away($url);
    }

    public function cancel(Request $request, Order $order, PolarClient $polar): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        if (! $order->auto_renew && blank($order->polar_subscription_id)) {
            return back()->with('status', 'Auto-renew is already off for this service.');
        }

        if ($order->polar_subscription_id) {
            try {
                $polar->cancelSubscription($order->polar_subscription_id);
            } catch (IntegrationException $exception) {
                return back()->with('error', 'Polar could not cancel the subscription: '.$exception->getMessage());
            }
        }

        $meta = $order->meta ?? [];
        $meta['subscription_status'] = 'canceled';
        $order->update(['auto_renew' => false, 'meta' => $meta]);

        Activity::log('order.auto_renew', 'Auto-renew turned off for order #'.$order->id.' ('.$order->item_name.').', ['order_id' => $order->id]);

        return back()->with('status', 'Auto-renew is off for '.$order->item_name.'. The service stays active until '.($order->renews_at?->format('M j, Y') ?? 'the end of the paid month').'.');
    }
}

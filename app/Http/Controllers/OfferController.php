<?php

namespace App\Http\Controllers;

use App\Exceptions\IntegrationException;
use App\Models\HostingPlan;
use App\Support\Promo;
use Illuminate\View\View;

class OfferController extends Controller
{
    /**
     * Public offer page for a promo code. Shares the code, the offer and the
     * eligible hosting plans. The code is applied when the visitor opens /cart?promo=CODE.
     */
    public function show(string $code): View
    {
        $code = strtoupper(trim($code));
        $promo = null;
        $error = null;

        try {
            $promo = Promo::find($code, fresh: true);
        } catch (IntegrationException) {
            $error = 'This offer cannot be checked right now. Try again in a minute.';
        }

        if ($error === null) {
            if (! $promo) {
                $error = 'This offer code was not found.';
            } elseif (! $promo->active || $promo->isExpired() || $promo->isExhausted()) {
                $error = 'This offer is not active.';
            }
        }

        $plans = collect();

        if ($promo && $error === null) {
            if ($promo->restricted) {
                $plans = $promo->productIds === []
                    ? collect()
                    : HostingPlan::active()->whereIn('polar_product_id', $promo->productIds)->get();
            } else {
                $plans = HostingPlan::active()->get();
            }
        }

        return view('offers.show', [
            'code' => $code,
            'promo' => $promo,
            'error' => $error,
            'plans' => $plans,
        ]);
    }
}

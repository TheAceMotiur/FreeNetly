<?php

namespace App\Support;

use App\Models\AbandonedCart;
use Illuminate\Support\Facades\URL;

/**
 * Sends one follow-up email to people who saved their email with a cart but
 * did not finish the order.
 */
class AbandonedCarts
{
    /**
     * @return array{sent: int}
     */
    public static function remind(): array
    {
        $rows = AbandonedCart::whereNull('reminded_at')
            ->where('updated_at', '<=', now()->subHour())
            ->get();

        $sent = 0;

        foreach ($rows as $row) {
            $cart = is_array($row->cart) ? $row->cart : [];

            if (empty($cart['domains']) && empty($cart['plans'])) {
                $row->delete();

                continue;
            }

            $restoreUrl = URL::temporarySignedRoute('cart.restore', now()->addDays(30), ['token' => $row->token]);
            $promoUrl = $row->coupon_code ? route('cart.index', ['promo' => $row->coupon_code]) : '';

            Notifier::abandonedCart($row->email, $restoreUrl, $promoUrl, (bool) $row->coupon_code);
            $row->update(['reminded_at' => now()]);
            $sent++;
        }

        return ['sent' => $sent];
    }
}

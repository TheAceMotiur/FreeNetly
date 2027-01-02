<?php

namespace App\Support;

use App\Exceptions\IntegrationException;
use App\Models\AbandonedCart;
use App\Models\HostingPlan;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Cart
{
    private const KEY = 'cart';

    private const COUPON_KEY = 'cart_coupon';

    /**
     * @return array{domains: list<array{name: string, tld: string, full: string, price: float, years: int}>, plans: list<array{plan_id: int, plan_name: string, domain: string, price: float, subdomain?: bool}>, addons: list<array{addon_id: int, name: string, price: float}>}
     */
    public static function all(): array
    {
        $cart = session(self::KEY, []);

        return [
            'domains' => array_values($cart['domains'] ?? []),
            'plans' => array_values($cart['plans'] ?? []),
            'addons' => array_values($cart['addons'] ?? []),
        ];
    }

    public static function count(): int
    {
        $cart = self::all();

        return count($cart['domains']) + count($cart['plans']) + count($cart['addons']);
    }

    public static function subtotal(): float
    {
        $total = 0.0;

        foreach (self::all()['domains'] as $item) {
            $total += $item['price'] * $item['years'];
        }

        foreach (self::all()['plans'] as $item) {
            $total += $item['price'];
        }

        foreach (self::all()['addons'] as $item) {
            $total += $item['price'];
        }

        return round($total, 2);
    }

    public static function couponCode(): ?string
    {
        $code = session(self::COUPON_KEY);

        return is_string($code) && $code !== '' ? $code : null;
    }

    /**
     * The saved promo code, but only while it can still be used with the
     * current subtotal. An expired or used-up code is ignored here.
     */
    public static function coupon(): ?Promo
    {
        $code = self::couponCode();

        if ($code === null) {
            return null;
        }

        try {
            $promo = Promo::find($code);
        } catch (IntegrationException) {
            return null;
        }

        if ($promo === null || ! $promo->isValidFor(self::subtotal(), self::eligibleSubtotal($promo))) {
            return null;
        }

        return $promo;
    }

    /**
     * The part of the subtotal a promo code can discount. A Polar code limited
     * to some products applies only to plans linked to those Polar products.
     */
    public static function eligibleSubtotal(Promo $promo): float
    {
        if (! $promo->restricted) {
            return self::subtotal();
        }

        $plans = self::all()['plans'];

        if ($plans === []) {
            return 0.0;
        }

        $linked = HostingPlan::whereIn('id', array_column($plans, 'plan_id'))->pluck('polar_product_id', 'id');
        $eligible = 0.0;

        foreach ($plans as $item) {
            $productId = $linked[$item['plan_id']] ?? null;

            if (is_string($productId) && $productId !== '' && in_array($productId, $promo->productIds, true)) {
                $eligible += (float) $item['price'];
            }
        }

        return round($eligible, 2);
    }

    /**
     * A message when the saved promo code no longer applies to the cart.
     * The code is removed in that case. Returns null while Polar cannot be
     * reached, so a short outage does not drop the code.
     */
    public static function couponNotice(): ?string
    {
        $code = self::couponCode();

        if ($code === null || self::coupon() !== null) {
            return null;
        }

        try {
            Promo::find($code);
        } catch (IntegrationException) {
            return null;
        }

        self::removeCoupon();

        return 'Promo code '.$code.' does not apply to your cart now, so it is removed.';
    }

    public static function discount(): float
    {
        $coupon = self::coupon();

        if ($coupon === null) {
            return 0.0;
        }

        return $coupon->discountFor(self::eligibleSubtotal($coupon));
    }

    public static function tax(): float
    {
        return Tax::on(round(max(0.0, self::subtotal() - self::discount()), 2));
    }

    public static function total(): float
    {
        return round(max(0.0, self::subtotal() - self::discount() + self::tax()), 2);
    }

    /**
     * Remember the email with the current cart, so one follow-up email can
     * bring the cart back on any device.
     */
    public static function saveAbandoned(string $email): void
    {
        $token = session('cart_token');

        if (! is_string($token) || $token === '') {
            $token = Str::random(48);
            session(['cart_token' => $token]);
        }

        AbandonedCart::updateOrCreate(
            ['token' => $token],
            [
                'email' => strtolower(trim($email)),
                'cart' => self::all(),
                'coupon_code' => self::couponCode(),
                'reminded_at' => null,
            ],
        );
    }

    /**
     * Put a saved cart back in this session.
     *
     * @param  array<string, mixed>  $cart
     */
    public static function restore(array $cart, ?string $couponCode = null): void
    {
        $domains = array_values(array_filter((array) ($cart['domains'] ?? []), fn ($item) => is_array($item) && isset($item['full'], $item['name'], $item['tld'], $item['price'], $item['years'])));
        $plans = array_values(array_filter((array) ($cart['plans'] ?? []), fn ($item) => is_array($item) && isset($item['plan_id'], $item['plan_name'], $item['domain'], $item['price'])));
        $addons = array_values(array_filter((array) ($cart['addons'] ?? []), fn ($item) => is_array($item) && isset($item['addon_id'], $item['name'], $item['price'])));

        session([self::KEY => ['domains' => $domains, 'plans' => $plans, 'addons' => $addons]]);

        if ($couponCode) {
            try {
                $promo = Promo::find($couponCode, fresh: true);

                if ($promo && $promo->active) {
                    session([self::COUPON_KEY => $promo->code]);
                } else {
                    session()->forget(self::COUPON_KEY);
                }
            } catch (IntegrationException) {
                // Keep the cart; the code can be added again in the cart.
            }
        } else {
            session()->forget(self::COUPON_KEY);
        }
    }

    /**
     * Save a promo code for this cart. Throws when the code cannot be used.
     */
    public static function applyCoupon(string $code): Promo
    {
        $code = strtoupper(trim($code));

        try {
            $promo = Promo::find($code, fresh: true);
        } catch (IntegrationException) {
            throw ValidationException::withMessages(['code' => 'Polar could not be reached to check this promo code. Try again.']);
        }

        if (! $promo || ! $promo->active) {
            throw ValidationException::withMessages(['code' => 'This promo code is not valid.']);
        }

        if ($promo->isExpired()) {
            throw ValidationException::withMessages(['code' => 'This promo code has expired.']);
        }

        if ($promo->isExhausted()) {
            throw ValidationException::withMessages(['code' => 'This promo code has reached its limit of uses.']);
        }

        $subtotal = self::subtotal();

        if ($subtotal <= 0) {
            throw ValidationException::withMessages(['code' => 'Add an item to your cart before you use a promo code.']);
        }

        if ($promo->minTotal !== null && $subtotal < $promo->minTotal) {
            throw ValidationException::withMessages([
                'code' => 'This promo code needs a subtotal of at least $'.number_format($promo->minTotal, 2).'.',
            ]);
        }

        if ($promo->restricted && self::eligibleSubtotal($promo) <= 0) {
            $planIds = array_column(self::all()['plans'], 'plan_id');
            $linked = $planIds === [] ? [] : HostingPlan::whereIn('id', $planIds)->pluck('polar_product_id', 'id')->all();
            $names = $promo->namesFor(array_values(array_filter(array_map(fn ($id) => is_string($id) ? $id : '', $linked))));
            $list = $names !== [] ? implode(', ', $names) : 'the selected hosting plans';

            throw ValidationException::withMessages([
                'code' => 'This promo code works only on these hosting plans: '.$list.'. Add one to your cart.',
            ]);
        }

        session([self::COUPON_KEY => $promo->code]);

        return $promo;
    }

    public static function removeCoupon(): void
    {
        session()->forget(self::COUPON_KEY);
    }

    /**
     * Returns false when the domain is already in the cart.
     */
    public static function addDomain(string $name, string $tld, float $price, int $years = 1): bool
    {
        $cart = self::all();
        $full = $name.'.'.$tld;

        foreach ($cart['domains'] as $item) {
            if ($item['full'] === $full) {
                return false;
            }
        }

        $cart['domains'][] = [
            'name' => $name,
            'tld' => $tld,
            'full' => $full,
            'price' => $price,
            'years' => $years,
        ];

        session([self::KEY => $cart]);

        return true;
    }

    public static function removeDomain(string $full): void
    {
        $cart = self::all();
        $cart['domains'] = array_values(array_filter($cart['domains'], fn ($item) => $item['full'] !== $full));

        session([self::KEY => $cart]);
    }

    /**
     * Returns false when this plan and domain are already in the cart.
     */
    public static function addPlan(int $planId, string $planName, string $domain, float $price, bool $subdomain = false): bool
    {
        $cart = self::all();

        foreach ($cart['plans'] as $item) {
            if ($item['plan_id'] === $planId && $item['domain'] === $domain) {
                return false;
            }
        }

        $cart['plans'][] = [
            'plan_id' => $planId,
            'plan_name' => $planName,
            'domain' => $domain,
            'price' => $price,
            'subdomain' => $subdomain,
        ];

        session([self::KEY => $cart]);

        return true;
    }

    public static function removePlan(int $index): void
    {
        $cart = self::all();

        if (isset($cart['plans'][$index])) {
            unset($cart['plans'][$index]);
            $cart['plans'] = array_values($cart['plans']);
            session([self::KEY => $cart]);
        }
    }

    /**
     * Add a one-time extra to the cart. Returns false when it is already there.
     */
    public static function addAddon(int $addonId, string $name, float $price): bool
    {
        $cart = self::all();

        foreach ($cart['addons'] as $item) {
            if ((int) $item['addon_id'] === $addonId) {
                return false;
            }
        }

        $cart['addons'][] = [
            'addon_id' => $addonId,
            'name' => $name,
            'price' => $price,
        ];

        session([self::KEY => $cart]);

        return true;
    }

    public static function removeAddon(int $addonId): void
    {
        $cart = self::all();
        $cart['addons'] = array_values(array_filter($cart['addons'], fn ($item) => (int) $item['addon_id'] !== $addonId));

        session([self::KEY => $cart]);
    }

    public static function clear(): void
    {
        session()->forget([self::KEY, self::COUPON_KEY]);
    }
}

<?php

namespace App\Support;

use App\Exceptions\IntegrationException;
use Illuminate\Validation\ValidationException;

class Cart
{
    private const KEY = 'cart';

    private const COUPON_KEY = 'cart_coupon';

    /**
     * @return array{domains: list<array{name: string, tld: string, full: string, price: float, years: int}>, plans: list<array{plan_id: int, plan_name: string, domain: string, price: float}>}
     */
    public static function all(): array
    {
        $cart = session(self::KEY, []);

        return [
            'domains' => array_values($cart['domains'] ?? []),
            'plans' => array_values($cart['plans'] ?? []),
        ];
    }

    public static function count(): int
    {
        $cart = self::all();

        return count($cart['domains']) + count($cart['plans']);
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

        if ($promo === null || ! $promo->isValidFor(self::subtotal())) {
            return null;
        }

        return $promo;
    }

    public static function discount(): float
    {
        $coupon = self::coupon();

        if ($coupon === null) {
            return 0.0;
        }

        return $coupon->discountFor(self::subtotal());
    }

    public static function total(): float
    {
        return round(max(0.0, self::subtotal() - self::discount()), 2);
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

        if ($promo !== null && $promo->restricted) {
            throw ValidationException::withMessages(['code' => 'This promo code works only on the Polar payment page.']);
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
    public static function addPlan(int $planId, string $planName, string $domain, float $price): bool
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

    public static function clear(): void
    {
        session()->forget([self::KEY, self::COUPON_KEY]);
    }
}

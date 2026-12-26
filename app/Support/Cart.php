<?php

namespace App\Support;

use App\Models\Coupon;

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
     * The saved promo code, only when it can still be used.
     */
    public static function coupon(): ?Coupon
    {
        $code = self::couponCode();

        if ($code === null) {
            return null;
        }

        $coupon = Coupon::where('code', $code)->first();

        if (! $coupon || $coupon->problem(self::subtotal()) !== null) {
            return null;
        }

        return $coupon;
    }

    public static function discount(): float
    {
        return self::coupon()?->discountFor(self::subtotal()) ?? 0.0;
    }

    public static function total(): float
    {
        return round(max(0.0, self::subtotal() - self::discount()), 2);
    }

    public static function setCoupon(?string $code): void
    {
        if ($code === null || trim($code) === '') {
            session()->forget(self::COUPON_KEY);

            return;
        }

        session([self::COUPON_KEY => strtoupper(trim($code))]);
    }

    public static function addDomain(string $name, string $tld, float $price, int $years = 1): void
    {
        $cart = self::all();
        $full = $name.'.'.$tld;

        foreach ($cart['domains'] as $item) {
            if ($item['full'] === $full) {
                session()->flash('status', $full.' is already in your cart.');

                return;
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
    }

    public static function removeDomain(string $full): void
    {
        $cart = self::all();
        $cart['domains'] = array_values(array_filter($cart['domains'], fn ($item) => $item['full'] !== $full));

        session([self::KEY => $cart]);
    }

    public static function addPlan(int $planId, string $planName, string $domain, float $price): void
    {
        $cart = self::all();

        foreach ($cart['plans'] as $item) {
            if ($item['plan_id'] === $planId && $item['domain'] === $domain) {
                session()->flash('status', $planName.' hosting for '.$domain.' is already in your cart.');

                return;
            }
        }

        $cart['plans'][] = [
            'plan_id' => $planId,
            'plan_name' => $planName,
            'domain' => $domain,
            'price' => $price,
        ];

        session([self::KEY => $cart]);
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

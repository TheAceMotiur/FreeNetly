<?php

namespace App\Support;

use App\Models\Coupon;
use App\Services\PolarClient;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * A promo code the customer can use in the cart: either a local cart coupon
 * or a discount created in Polar (Admin → Promo codes).
 */
class Promo
{
    /**
     * Per-request cache of Polar lookups, so one page load asks Polar once.
     *
     * @var array<string, self|null>
     */
    private static array $polarCache = [];

    public function __construct(
        public string $code,
        public string $type,
        public float $value,
        public ?float $minTotal,
        public ?CarbonInterface $expiresAt,
        public ?int $maxUses,
        public int $usedCount,
        public bool $active,
        public string $source,
        public ?int $localId = null,
        public ?string $polarId = null,
        public bool $restricted = false,
        public array $productIds = [],
        public array $productNames = [],
    ) {}

    public static function fromCoupon(Coupon $coupon): self
    {
        return new self(
            code: $coupon->code,
            type: $coupon->type === 'fixed' ? 'fixed' : 'percent',
            value: (float) $coupon->value,
            minTotal: $coupon->min_total !== null ? (float) $coupon->min_total : null,
            expiresAt: $coupon->expires_at?->copy()->endOfDay(),
            maxUses: $coupon->max_uses,
            usedCount: (int) $coupon->used_count,
            active: (bool) $coupon->is_active,
            source: 'local',
            localId: $coupon->id,
        );
    }

    /**
     * @param  array<string, mixed>  $discount
     */
    public static function fromPolar(array $discount): self
    {
        $type = (string) ($discount['type'] ?? '');

        if ($type === 'percentage') {
            $type = 'percent';
            $value = ((int) ($discount['basis_points'] ?? 0)) / 100;
        } else {
            $type = 'fixed';
            $cents = $discount['amounts']['usd'] ?? $discount['amount'] ?? 0;
            $value = ((float) $cents) / 100;
        }

        $startsAt = is_string($discount['starts_at'] ?? null) ? Carbon::parse($discount['starts_at']) : null;
        $endsAt = is_string($discount['ends_at'] ?? null) ? Carbon::parse($discount['ends_at']) : null;
        $active = $startsAt === null || ! $startsAt->isFuture();

        $productIds = [];
        $productNames = [];

        foreach (($discount['products'] ?? []) as $product) {
            if (is_array($product) && isset($product['id'])) {
                $id = (string) $product['id'];
                $productIds[] = $id;
                $productNames[$id] = (string) ($product['name'] ?? $id);
            }
        }

        return new self(
            code: strtoupper((string) ($discount['code'] ?? '')),
            type: $type,
            value: $value,
            minTotal: null,
            expiresAt: $endsAt,
            maxUses: isset($discount['max_redemptions']) ? (int) $discount['max_redemptions'] : null,
            usedCount: (int) ($discount['redemptions_count'] ?? 0),
            active: $active,
            source: 'polar',
            polarId: is_string($discount['id'] ?? null) ? $discount['id'] : null,
            restricted: $productIds !== [],
            productIds: $productIds,
            productNames: $productNames,
        );
    }

    /**
     * Find a local cart coupon first, then a Polar discount.
     *
     * @throws \App\Exceptions\IntegrationException when Polar cannot be reached
     */
    public static function find(string $code, bool $fresh = false): ?self
    {
        $code = strtoupper(trim($code));

        if ($code === '') {
            return null;
        }

        $coupon = Coupon::where('code', $code)->first();

        if ($coupon !== null) {
            return self::fromCoupon($coupon);
        }

        return self::findPolar($code, $fresh);
    }

    /**
     * @throws \App\Exceptions\IntegrationException when Polar cannot be reached
     */
    public static function findPolar(string $code, bool $fresh = false): ?self
    {
        $polar = app(PolarClient::class);

        if (! $polar->configured()) {
            return null;
        }

        $key = $polar->environment().'|'.$code;

        if (! $fresh && array_key_exists($key, self::$polarCache)) {
            return self::$polarCache[$key];
        }

        $discount = $polar->findDiscountByCode($code);
        $promo = $discount !== null ? self::fromPolar($discount) : null;

        self::$polarCache[$key] = $promo;

        return $promo;
    }

    public function isExpired(): bool
    {
        return $this->expiresAt !== null && $this->expiresAt->isPast();
    }

    public function isExhausted(): bool
    {
        return $this->maxUses !== null && $this->usedCount >= $this->maxUses;
    }

    /**
     * A product-limited code needs an eligible subtotal above zero.
     */
    public function isValidFor(float $subtotal, float $eligibleSubtotal = 0.0): bool
    {
        if (! $this->active || $this->isExpired() || $this->isExhausted()) {
            return false;
        }

        if ($subtotal <= 0) {
            return false;
        }

        if ($this->restricted && $eligibleSubtotal <= 0) {
            return false;
        }

        return $this->minTotal === null || $subtotal >= $this->minTotal;
    }

    /**
     * The names of the selected products that match this cart's plans.
     *
     * @param  list<string>  $productIds
     * @return list<string>
     */
    public function namesFor(array $productIds): array
    {
        $names = [];

        foreach ($this->productIds as $id) {
            if (in_array($id, $productIds, true)) {
                $names[] = $this->productNames[$id] ?? $id;
            }
        }

        return $names;
    }

    public function discountFor(float $subtotal): float
    {
        $discount = $this->type === 'fixed' ? $this->value : $subtotal * $this->value / 100;

        return round(min(max($discount, 0.0), $subtotal), 2);
    }

    public function label(): string
    {
        if ($this->type === 'fixed') {
            return '$'.number_format($this->value, 2);
        }

        return rtrim(rtrim(number_format($this->value, 2, '.', ''), '0'), '.').'%';
    }
}

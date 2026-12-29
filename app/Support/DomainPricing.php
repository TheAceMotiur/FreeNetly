<?php

namespace App\Support;

use App\Models\DomainTld;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Domain extension prices. Imported NameSilo rows are used when they exist;
 * otherwise the site uses the static list in config/domains.php.
 */
class DomainPricing
{
    /**
     * @return array<string, array{price: float, renewal_price: float, transfer_price: float, label: string, cost: float|null, featured: bool}>
     */
    public static function all(): array
    {
        $imported = self::imported();

        if ($imported !== null) {
            return $imported;
        }

        return self::fallback();
    }

    /**
     * Extensions for the homepage highlights. These are the featured list from
     * config, limited to extensions that are imported and on sale.
     *
     * @return array<string, array{price: float, renewal_price: float, transfer_price: float, label: string, cost: float|null, featured: bool}>
     */
    public static function highlights(): array
    {
        $all = self::all();
        $featured = array_filter($all, fn (array $info): bool => $info['featured'] === true);

        if ($featured !== []) {
            return $featured;
        }

        return array_slice($all, 0, 8, true);
    }

    /**
     * Automatic registration, renewal and transfer prices for a TLD row.
     *
     * @return array{price: float, renewal_price: float, transfer_price: float}
     */
    public static function pricesForRow(DomainTld $row): array
    {
        $registration = (float) $row->registration_cost;
        $renewal = (float) ($row->renewal_cost ?? $registration);
        $transfer = (float) ($row->transfer_cost ?? $registration);

        return [
            'price' => self::salePrice($registration),
            'renewal_price' => self::salePrice($renewal),
            'transfer_price' => self::salePrice($transfer),
        ];
    }

    /**
     * Registration price for a TLD, or null when the TLD is not on sale.
     */
    public static function registrationPrice(string $tld): ?float
    {
        $info = self::all()[strtolower(trim($tld))] ?? null;

        return $info['price'] ?? null;
    }

    /**
     * Total Polar fee percentage, including the non-US card fee when enabled.
     */
    public static function polarFeePercent(): float
    {
        $percent = (float) config('polar.fee_percent', 5.0);

        if ((bool) config('polar.include_non_us_fee', true)) {
            $percent += (float) config('polar.non_us_fee_percent', 1.5);
        }

        return $percent;
    }

    /**
     * Sale price from the registrar cost, Polar card fees and the wanted profit.
     *
     * Polar takes a percentage of the sale price plus a fixed fee, so the fee
     * is inside the price. The default includes the non-US card fee for every
     * sale. The result is rounded up to the next cent.
     */
    public static function salePrice(float $cost, ?float $profit = null): float
    {
        $profit ??= (float) config('domains.profit', 1.00);
        $percent = self::polarFeePercent();
        $fixed = (float) config('polar.fee_fixed', 0.50);
        $divisor = 1 - ($percent / 100);

        if ($divisor <= 0) {
            $divisor = 0.01;
        }

        $price = ($cost + $profit + $fixed) / $divisor;

        return ceil(round($price * 100, 6)) / 100;
    }

    public static function labelFor(string $tld): string
    {
        $tld = strtolower(trim($tld));
        $label = config('domains.labels.'.$tld);

        if (is_string($label) && $label !== '') {
            return $label;
        }

        $fallback = config('domains.tlds.'.$tld.'.label');

        return is_string($fallback) && $fallback !== '' ? $fallback : 'Domain extension';
    }

    /**
     * Imported rows that are on sale. Returns null when no rows are imported so
     * the static config fallback can be used. Disabled rows are left out.
     *
     * @return array<string, array{price: float, renewal_price: float, transfer_price: float, label: string, cost: float|null, featured: bool}>|null
     */
    private static function imported(): ?array
    {
        try {
            if (! Schema::hasTable('domain_tlds')) {
                return null;
            }

            $rows = DomainTld::query()->orderBy('sort_order')->orderBy('tld')->get();
            $hasActive = Schema::hasColumn('domain_tlds', 'is_active');
        } catch (Throwable) {
            return null;
        }

        if ($rows->isEmpty()) {
            return null;
        }

        $out = [];

        foreach ($rows as $row) {
            // Older databases may not have the admin control columns yet.
            if ($hasActive && ! (bool) $row->is_active) {
                continue;
            }

            $price = (float) $row->price;
            $tld = strtolower((string) $row->tld);

            $out[$tld] = [
                'price' => $price,
                'renewal_price' => (float) ($row->renewal_price ?: $price),
                'transfer_price' => (float) ($row->transfer_price ?: $price),
                'label' => $row->label !== null && $row->label !== '' ? (string) $row->label : self::labelFor($tld),
                'cost' => $row->registration_cost !== null ? (float) $row->registration_cost : null,
                'featured' => (bool) $row->is_highlight,
            ];
        }

        return $out;
    }

    /**
     * @return array<string, array{price: float, renewal_price: float, transfer_price: float, label: string, cost: float|null, featured: bool}>
     */
    private static function fallback(): array
    {
        $highlights = array_map(
            fn (mixed $tld): string => strtolower(trim((string) $tld)),
            (array) config('domains.highlight_tlds', [])
        );

        $out = [];

        foreach ((array) config('domains.tlds', []) as $tld => $info) {
            $tld = strtolower((string) $tld);
            $price = (float) ($info['price'] ?? 0);

            $out[$tld] = [
                'price' => $price,
                'renewal_price' => (float) ($info['renewal_price'] ?? $price),
                'transfer_price' => (float) ($info['transfer_price'] ?? $price),
                'label' => (string) ($info['label'] ?? self::labelFor($tld)),
                'cost' => null,
                'featured' => in_array($tld, $highlights, true),
            ];
        }

        return $out;
    }
}

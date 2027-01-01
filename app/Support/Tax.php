<?php

namespace App\Support;

/**
 * Sales tax (VAT / GST) and the business details shown on invoices.
 */
class Tax
{
    public static function rate(): float
    {
        return round(min(50.0, max(0.0, (float) Settings::get('tax_rate', '0'))), 2);
    }

    public static function label(): string
    {
        $label = trim((string) Settings::get('tax_label', 'Tax'));

        return $label !== '' ? $label : 'Tax';
    }

    public static function on(float $amount): float
    {
        if ($amount <= 0 || self::rate() <= 0) {
            return 0.0;
        }

        return round($amount * self::rate() / 100, 2);
    }

    /**
     * @return array{name: string, address: string, email: string, tax_number: string}
     */
    public static function business(): array
    {
        return [
            'name' => trim((string) Settings::get('business_name', 'FreeNetly')) ?: 'FreeNetly',
            'address' => trim((string) Settings::get('business_address', '')),
            'email' => trim((string) Settings::get('business_email', (string) config('mail.from.address'))),
            'tax_number' => trim((string) Settings::get('business_tax_number', '')),
        ];
    }
}

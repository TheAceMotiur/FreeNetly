<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

/**
 * Integration details saved from the admin panel.
 *
 * Secret values (API tokens and keys) are encrypted in the database.
 * When a setting is empty or missing, the value from .env is used.
 */
class Settings
{
    /**
     * @var list<string>
     */
    public const SECRET_KEYS = [
        'freenetly_token',
        'freenetly_password',
        'namesilo_api_key',
        'mail_password',
        'polar_access_token',
        'polar_webhook_secret',
        'billing_api_key',
        'spaceship_api_key',
        'spaceship_api_secret',
    ];

    /**
     * Config key => setting key.
     *
     * @var array<string, string>
     */
    private const CONFIG_MAP = [
        'freenetly.url' => 'freenetly_url',
        'freenetly.username' => 'freenetly_username',
        'freenetly.password' => 'freenetly_password',
        'freenetly.token' => 'freenetly_token',
        'freenetly.insecure' => 'freenetly_insecure',
        'namesilo.api_key' => 'namesilo_api_key',
        'namesilo.environment' => 'namesilo_env',
        'polar.access_token' => 'polar_access_token',
        'polar.webhook_secret' => 'polar_webhook_secret',
        'polar.environment' => 'polar_environment',
        'polar.product_id' => 'polar_product_id',
        'polar.fee_percent' => 'polar_fee_percent',
        'polar.fee_fixed' => 'polar_fee_fixed',
        'polar.non_us_fee_percent' => 'polar_non_us_fee_percent',
        'polar.include_non_us_fee' => 'polar_include_non_us_fee',
        'billing.api_key' => 'billing_api_key',
        'domains.profit' => 'domain_profit',
        'mail.default' => 'mail_mailer',
        'mail.mailers.smtp.host' => 'mail_host',
        'mail.mailers.smtp.username' => 'mail_username',
        'mail.mailers.smtp.password' => 'mail_password',
        'mail.from.address' => 'mail_from_address',
        'mail.from.name' => 'mail_from_name',
    ];

    public static function get(string $key, ?string $default = null): ?string
    {
        $rows = self::rows();

        if (! array_key_exists($key, $rows) || $rows[$key] === null || $rows[$key] === '') {
            return $default;
        }

        if (in_array($key, self::SECRET_KEYS, true)) {
            try {
                return Crypt::decryptString((string) $rows[$key]);
            } catch (\Throwable) {
                return $default;
            }
        }

        return (string) $rows[$key];
    }

    public static function set(string $key, ?string $value): void
    {
        $value = $value === null ? '' : trim($value);

        if ($value === '') {
            try {
                Setting::query()->where('key', $key)->delete();
            } catch (\Throwable) {
                // Table not ready yet.
            }

            return;
        }

        if (in_array($key, self::SECRET_KEYS, true)) {
            $value = Crypt::encryptString($value);
        }

        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /**
     * Put saved settings on top of the config values from .env.
     */
    public static function applyToConfig(): void
    {
        $rows = self::rows();

        if ($rows === []) {
            return;
        }

        foreach (self::CONFIG_MAP as $configKey => $settingKey) {
            $value = self::valueFrom($rows, $settingKey);

            if ($value !== null) {
                config([$configKey => $value]);
            }
        }

        $ns1 = self::valueFrom($rows, 'namesilo_ns1');
        $ns2 = self::valueFrom($rows, 'namesilo_ns2');

        if ($ns1 !== null || $ns2 !== null) {
            $current = array_values((array) config('namesilo.nameservers', []));

            config(['namesilo.nameservers' => array_values(array_filter([
                $ns1 ?? ($current[0] ?? 'ns1.freenetly.com'),
                $ns2 ?? ($current[1] ?? 'ns2.freenetly.com'),
            ]))]);
        }

        $port = self::valueFrom($rows, 'mail_port');

        if ($port !== null) {
            config(['mail.mailers.smtp.port' => (int) $port]);
        }

        $encryption = self::valueFrom($rows, 'mail_encryption');

        if ($encryption !== null) {
            config(['mail.mailers.smtp.scheme' => match (strtolower($encryption)) {
                'ssl', 'smtps' => 'smtps',
                'tls', 'smtp' => 'smtp',
                default => null,
            }]);
        }
    }

    /**
     * @return array<string, string|null>
     */
    private static function rows(): array
    {
        try {
            if (! Schema::hasTable('settings')) {
                return [];
            }

            return Setting::query()->pluck('value', 'key')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param  array<string, string|null>  $rows
     */
    private static function valueFrom(array $rows, string $key): ?string
    {
        if (! array_key_exists($key, $rows) || $rows[$key] === null || $rows[$key] === '') {
            return null;
        }

        if (in_array($key, self::SECRET_KEYS, true)) {
            try {
                return Crypt::decryptString((string) $rows[$key]);
            } catch (\Throwable) {
                return null;
            }
        }

        return (string) $rows[$key];
    }
}

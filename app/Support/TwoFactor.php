<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Time-based one-time codes for authenticator apps (TOTP, RFC 6238) and
 * one-time backup codes. Uses the standard 30 second step, SHA1 and 6 digits.
 */
class TwoFactor
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public const PERIOD = 30;

    public const DIGITS = 6;

    /**
     * A new random base32 secret (160 bits).
     */
    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    /**
     * The 6-digit code for a secret at a given time.
     */
    public static function codeAt(string $secret, int $timestamp): string
    {
        $key = self::base32Decode($secret);

        if ($key === '') {
            return '';
        }

        $counter = intdiv($timestamp, self::PERIOD);
        $binary = pack('N2', ($counter >> 32) & 0xFFFFFFFF, $counter & 0xFFFFFFFF);
        $hash = hash_hmac('sha1', $binary, $key, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($value % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    public static function currentCode(string $secret, ?int $timestamp = null): string
    {
        return self::codeAt($secret, $timestamp ?? time());
    }

    /**
     * Check a code, also accepting the step before and after to allow for
     * small clock differences. A code that was already used is refused.
     */
    public static function verify(string $secret, string $code, int $window = 1): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (! ctype_digit($code) || strlen($code) !== self::DIGITS || trim($secret) === '') {
            return false;
        }

        $now = intdiv(time(), self::PERIOD);

        for ($step = -$window; $step <= $window; $step++) {
            $expected = self::codeForStep($secret, $now + $step);

            if ($expected !== '' && hash_equals($expected, $code)) {
                // The same code cannot be used twice inside its time window.
                return Cache::add('totp:'.$now + $step.':'.substr(hash('sha256', $secret), 0, 16).':'.$code, true, self::PERIOD * 2);
            }
        }

        return false;
    }

    private static function codeForStep(string $secret, int $step): string
    {
        return self::codeAt($secret, $step * self::PERIOD);
    }

    /**
     * The link to open in an authenticator app.
     */
    public static function otpauthUrl(User $user, string $secret): string
    {
        $issuer = 'FreeNetly';
        $label = $issuer.':'.$user->email;

        return 'otpauth://totp/'.rawurlencode($label)
            .'?secret='.rawurlencode($secret)
            .'&issuer='.rawurlencode($issuer)
            .'&algorithm=SHA1&digits='.self::DIGITS.'&period='.self::PERIOD;
    }

    /**
     * Plain backup codes like ABCD-EFGH. Shown once, stored hashed.
     *
     * @return list<string>
     */
    public static function backupCodes(int $count = 8): array
    {
        $codes = [];

        for ($i = 0; $i < $count; $i++) {
            $block = '';
            $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

            for ($j = 0; $j < 8; $j++) {
                $block .= $chars[random_int(0, strlen($chars) - 1)];
            }

            $codes[] = substr($block, 0, 4).'-'.substr($block, 4, 4);
        }

        return $codes;
    }

    public static function normalizeBackupCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }

    public static function hashBackupCode(string $normalized): string
    {
        return hash('sha256', 'freenetly-backup:'.$normalized);
    }

    /**
     * @param  list<string>  $codes  plain codes
     * @return list<string> hashed codes for storage
     */
    public static function hashBackupCodes(array $codes): array
    {
        return array_map(fn ($code) => self::hashBackupCode(self::normalizeBackupCode($code)), $codes);
    }

    private static function base32Encode(string $data): string
    {
        $bits = '';

        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $out = '';

        foreach (str_split($bits, 5) as $chunk) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            $out .= self::ALPHABET[bindec($chunk)];
        }

        return $out;
    }

    private static function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[\s=-]+/', '', $secret) ?? '');
        $bits = '';

        for ($i = 0; $i < strlen($secret); $i++) {
            $pos = strpos(self::ALPHABET, $secret[$i]);

            if ($pos === false) {
                return '';
            }

            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        $out = '';

        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}

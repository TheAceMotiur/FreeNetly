<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserRecoveryCode;

/**
 * One-time recovery codes for two factor login. The panel stores only a hash.
 */
class RecoveryCodes
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Make 10 new codes and remove the old ones. Return the plain codes once.
     *
     * @return list<string>
     */
    public static function regenerate(User $user): array
    {
        UserRecoveryCode::where('user_id', $user->id)->delete();

        $codes = [];

        for ($i = 0; $i < 10; $i++) {
            $plain = self::random().'-'.self::random();
            $codes[] = $plain;

            UserRecoveryCode::create([
                'user_id' => $user->id,
                'code_hash' => hash('sha256', self::normalize($plain)),
            ]);
        }

        return $codes;
    }

    /**
     * Use one code. A used code cannot work again.
     */
    public static function consume(User $user, string $code): bool
    {
        $normalized = self::normalize($code);

        if (strlen($normalized) !== 8) {
            return false;
        }

        $row = UserRecoveryCode::where('user_id', $user->id)
            ->where('code_hash', hash('sha256', $normalized))
            ->whereNull('used_at')
            ->first();

        if ($row === null) {
            return false;
        }

        $row->update(['used_at' => now()]);

        return true;
    }

    public static function remaining(User $user): int
    {
        return UserRecoveryCode::where('user_id', $user->id)->whereNull('used_at')->count();
    }

    public static function clear(User $user): void
    {
        UserRecoveryCode::where('user_id', $user->id)->delete();
    }

    public static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }

    private static function random(): string
    {
        $value = '';

        for ($i = 0; $i < 4; $i++) {
            $value .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $value;
    }
}

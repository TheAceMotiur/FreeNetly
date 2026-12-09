<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * TOTP two-factor sign-in. A code is required after the password, and eight
 * one-time recovery codes are kept hashed for a lost authenticator.
 */
class TwoFactorService
{
    public function __construct(private readonly Totp $totp) {}

    /**
     * @return array{secret: string, uri: string, recovery_codes: array<int, string>}
     */
    public function begin(User $user): array
    {
        $secret = $this->totp->generateSecret();
        $codes = $this->totp->recoveryCodes();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => json_encode(array_map(
                static fn (string $code): string => Hash::make($code),
                $codes,
            )),
            'two_factor_confirmed_at' => null,
        ])->save();

        return [
            'secret' => $secret,
            'uri' => $this->totp->uri($secret, (string) $user->email),
            'recovery_codes' => $codes,
        ];
    }

    public function confirm(User $user, string $code): void
    {
        if ($user->two_factor_secret === null) {
            throw ValidationException::withMessages(['code' => 'Start two-factor setup first.']);
        }

        if (! $this->totp->verify($user->two_factor_secret, $code)) {
            throw ValidationException::withMessages(['code' => 'That code is not correct. Try the next one.']);
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
    }

    public function enabled(User $user): bool
    {
        return $user->two_factor_secret !== null && $user->two_factor_confirmed_at !== null;
    }

    public function verify(User $user, string $code): bool
    {
        $code = strtoupper(trim($code));
        $secret = (string) $user->two_factor_secret;

        if ($secret !== '' && $this->totp->verify($secret, $code)) {
            return true;
        }

        return $this->useRecoveryCode($user, $code);
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    /**
     * @return array<int, string>
     */
    public function recoveryCodes(User $user): array
    {
        $stored = json_decode((string) $user->two_factor_recovery_codes, true);

        return is_array($stored) ? $stored : [];
    }

    private function useRecoveryCode(User $user, string $code): bool
    {
        $codes = $this->recoveryCodes($user);

        foreach ($codes as $index => $hash) {
            if (Hash::check($code, $hash)) {
                unset($codes[$index]);
                $user->forceFill(['two_factor_recovery_codes' => json_encode(array_values($codes))])->save();

                return true;
            }
        }

        return false;
    }
}

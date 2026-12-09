<?php

namespace App\Services;

use App\Models\BlockedIp;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Stops a sign-in address that fails too often, checks the allow list of an
 * account, and states the password rule the panel uses everywhere.
 */
class SecurityGuard
{
    public function isBlocked(?string $ip): bool
    {
        if ($ip === null || $ip === '') {
            return false;
        }

        $block = BlockedIp::query()->where('ip', $ip)->first();

        return $block instanceof BlockedIp && $block->isActive();
    }

    public function noteFailure(?string $ip): void
    {
        if ($ip === null || $ip === '') {
            return;
        }

        $max = max(1, (int) config('panel.security.max_attempts', 5));
        $minutes = max(1, (int) config('panel.security.block_minutes', 15));

        $block = BlockedIp::query()->firstOrNew(['ip' => $ip]);
        $block->attempts = (int) $block->attempts + 1;
        $block->reason = 'Too many failed sign-ins.';

        if ($block->attempts >= $max) {
            $block->blocked_until = now()->addMinutes($minutes);
        }

        $block->save();
    }

    public function clear(?string $ip): void
    {
        if ($ip === null || $ip === '') {
            return;
        }

        BlockedIp::query()->where('ip', $ip)->delete();
    }

    /**
     * @return Collection<int, BlockedIp>
     */
    public function blocked(): Collection
    {
        return BlockedIp::query()->orderByDesc('blocked_until')->get();
    }

    /**
     * @return array<int, string>
     */
    public function passwordRules(): array
    {
        $rules = ['string', 'min:'.max(8, (int) config('panel.security.min_password', 8))];

        if (config('panel.security.password_policy', true)) {
            $rules[] = 'regex:/[A-Z]/';
            $rules[] = 'regex:/[a-z]/';
            $rules[] = 'regex:/[0-9]/';
        }

        return $rules;
    }

    public function passwordError(string $password): ?string
    {
        $minimum = max(8, (int) config('panel.security.min_password', 8));

        if (strlen($password) < $minimum) {
            return 'The password needs at least '.$minimum.' characters.';
        }

        if (! config('panel.security.password_policy', true)) {
            return null;
        }

        if (preg_match('/[A-Z]/', $password) !== 1
            || preg_match('/[a-z]/', $password) !== 1
            || preg_match('/[0-9]/', $password) !== 1) {
            return 'The password needs an upper case letter, a lower case letter and a digit.';
        }

        return null;
    }

    public function ipAllowed(User $user, ?string $ip): bool
    {
        $list = $user->loginIpList();

        if ($list === [] || $ip === null) {
            return true;
        }

        return in_array($ip, $list, true);
    }
}

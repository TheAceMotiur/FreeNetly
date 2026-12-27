<?php

namespace App\Support;

use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Str;
use Throwable;

/**
 * Gives the referring customer a one-time cart coupon when a friend they
 * invited pays their first invoice.
 */
class ReferralRewards
{
    public static function handle(Invoice $invoice): void
    {
        try {
            $invoice->loadMissing('user');
            $user = $invoice->user;

            if (! $user || ! $user->referred_by || $user->referral_rewarded_at) {
                return;
            }

            $referrer = User::find($user->referred_by);

            if (! $referrer) {
                $user->forceFill(['referral_rewarded_at' => now()])->save();

                return;
            }

            $amount = round(min(500.0, max(0.0, (float) Settings::get('referral_reward', '5'))), 2);

            if ($amount <= 0) {
                $user->forceFill(['referral_rewarded_at' => now()])->save();

                return;
            }

            $coupon = Coupon::create([
                'code' => self::uniqueCode(),
                'type' => 'fixed',
                'value' => $amount,
                'min_total' => null,
                'expires_at' => now()->addDays(90)->toDateString(),
                'max_uses' => 1,
                'used_count' => 0,
                'is_active' => true,
            ]);

            $user->forceFill(['referral_rewarded_at' => now()])->save();

            Notifier::referralReward($referrer, $coupon, $user);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private static function uniqueCode(): string
    {
        do {
            $code = 'REF-'.strtoupper(Str::random(6));
        } while (Coupon::where('code', $code)->exists());

        return $code;
    }
}

<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\User;
use Throwable;

/**
 * Gives the referring customer account credit when a friend they invited
 * pays their first invoice. The credit is applied to the next order.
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

            Credit::add($referrer, $amount, 'referral', 'Referral reward: '.$user->name.' placed a first order', [
                'referred_user_id' => $user->id,
            ]);

            $user->forceFill(['referral_rewarded_at' => now()])->save();

            $referrer->refresh();
            Notifier::referralReward($referrer, $amount, $user->name, Credit::balance($referrer));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}

<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;

/**
 * Ends a trial, and sends a win-back note to an account that was suspended a
 * month ago. Billing itself stays in WHMCS.
 */
class LifecycleWatch
{
    public function __construct(private readonly PanelMailer $mailer) {}

    /**
     * @return array{trials: int, winback: int}
     */
    public function run(): array
    {
        $trials = 0;
        $winback = 0;

        $expired = User::query()
            ->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '<=', now())
            ->whereNull('suspended_at')
            ->get();

        foreach ($expired as $account) {
            $account->forceFill(['suspended_at' => now()])->save();

            ActivityLog::record(
                'account.trial_ended',
                $account->email.' was suspended because the trial ended.',
                $account,
                [],
                'panel',
            );

            $this->mailer->trialEnded($account);
            $trials++;
        }

        $quiet = User::query()
            ->whereNotNull('suspended_at')
            ->where('suspended_at', '<=', now()->subDays(30))
            ->whereNull('winback_sent_at')
            ->get();

        foreach ($quiet as $account) {
            $this->mailer->winback($account);
            $account->forceFill(['winback_sent_at' => now()])->save();
            $winback++;
        }

        return ['trials' => $trials, 'winback' => $winback];
    }
}

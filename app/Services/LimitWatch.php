<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Mails an account when a metered limit is at 80% or more. One notice per day
 * per account, so a full mailbox is not mailed every minute.
 */
class LimitWatch
{
    public function __construct(
        private readonly AccountLimits $limits,
        private readonly PanelMailer $mailer,
        private readonly BandwidthGuard $bandwidth,
    ) {}

    /**
     * @return array{checked: int, notified: int}
     */
    public function run(bool $force = false): array
    {
        $checked = 0;
        $notified = 0;

        $accounts = User::query()
            ->where('role', '!=', UserRole::Admin->value)
            ->whereNull('suspended_at')
            ->get();

        foreach ($accounts as $account) {
            $checked++;

            if ($this->bandwidth->state($account)['throttled']) {
                $this->bandwidth->apply($account);
            }

            $rows = array_filter(
                $this->limits->summary($account),
                static fn (array $row): bool => in_array($row['state'], ['warning', 'full'], true),
            );

            if ($rows === []) {
                continue;
            }

            if (! $force && $account->limit_notice_at !== null && $account->limit_notice_at->gt(now()->subDay())) {
                continue;
            }

            $this->mailer->limitWarning($account, $rows);
            $account->forceFill(['limit_notice_at' => now()])->save();
            $notified++;
        }

        return ['checked' => $checked, 'notified' => $notified];
    }
}

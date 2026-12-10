<?php

namespace App\Services;

use App\Models\UsageSnapshot;
use App\Models\User;
use App\Models\Website;

/**
 * Traffic of the month, a small series for the account page, and a speed cap
 * once the account passes its plan. A capped site still works, only slower.
 */
class BandwidthGuard
{
    public function __construct(private readonly AccountLimits $limits) {}

    /**
     * @return array<int, array{date: string, mb: int}>
     */
    public function series(User $user, int $days = 30): array
    {
        $days = max(1, min(90, $days));

        return UsageSnapshot::query()
            ->where('user_id', $user->id)
            ->where('captured_on', '>=', now()->subDays($days)->toDateString())
            ->orderBy('captured_on')
            ->get()
            ->groupBy(fn (UsageSnapshot $row): string => $row->captured_on?->toDateString() ?? '')
            ->map(fn ($rows, string $date): array => [
                'date' => $date,
                'mb' => (int) $rows->sum('bandwidth_mb'),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{used_mb: int, limit_mb: int, percent: int, throttled: bool, kbps: int|null}
     */
    public function state(User $user): array
    {
        $used = $this->limits->used($user, 'bandwidth_mb');
        $limit = $this->limits->limit($user, 'bandwidth_mb');
        $percent = $limit <= 0 ? 0 : (int) min(200, round($used / $limit * 100));

        return [
            'used_mb' => $used,
            'limit_mb' => $limit,
            'percent' => $percent,
            'throttled' => $limit > 0 && $used >= $limit,
            'kbps' => $limit > 0 && $used >= $limit ? $this->cap() : null,
        ];
    }

    /**
     * Put the cap on the sites of an account that passed its traffic plan.
     *
     * @return array{capped: int, kbps: int|null}
     */
    public function apply(User $user): array
    {
        $state = $this->state($user);

        if (! $state['throttled']) {
            return ['capped' => 0, 'kbps' => null];
        }

        $capped = Website::query()->where('user_id', $user->id)->update(['throttle_kbps' => $state['kbps']]);

        return ['capped' => $capped, 'kbps' => $state['kbps']];
    }

    /**
     * @return array{released: int}
     */
    public function release(User $user): array
    {
        return ['released' => Website::query()->where('user_id', $user->id)->update(['throttle_kbps' => null])];
    }

    private function cap(): int
    {
        return max(64, (int) config('panel.bandwidth.cap_kbps', 512));
    }
}

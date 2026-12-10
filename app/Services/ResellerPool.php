<?php

namespace App\Services;

use App\Models\User;

/**
 * The total an account may sell to its clients. A reseller may not sell more
 * disk or traffic than it owns; this page shows how much is sold and used.
 */
class ResellerPool
{
    public function __construct(private readonly AccountLimits $limits) {}

    /**
     * @return array<string, array{used: int, limit: int, percent: int, sold: int}>
     */
    public function summary(User $reseller): array
    {
        $clients = $reseller->clients()->get();
        $rows = [];

        foreach (['disk_mb', 'bandwidth_mb'] as $key) {
            $used = $this->limits->used($reseller, $key);

            foreach ($clients as $client) {
                $used += $this->limits->used($client, $key);
            }

            $limit = $this->limits->limit($reseller, $key);
            $sold = (int) $clients->sum(fn (User $client): int => $this->limits->limit($client, $key));
            $percent = $limit <= 0 ? 0 : (int) min(100, round($used / $limit * 100));

            $rows[$key] = [
                'used' => $used,
                'limit' => $limit,
                'percent' => $percent,
                'sold' => $sold,
            ];
        }

        return $rows;
    }
}

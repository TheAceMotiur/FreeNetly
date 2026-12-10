<?php

namespace App\Services;

use App\Models\PanelEvent;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * One log for scheduled work. A command writes a row for each run, and the
 * watch command reads the failed rows, so a broken job is seen without
 * reading the scheduler log.
 */
class PanelEvents
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function record(string $kind, string $status, string $message = '', array $meta = []): PanelEvent
    {
        return PanelEvent::query()->create([
            'kind' => $kind,
            'status' => $status,
            'message' => $message === '' ? null : $message,
            'meta' => $meta === [] ? null : $meta,
            'ran_at' => now(),
        ]);
    }

    /**
     * @return Collection<int, PanelEvent>
     */
    public function failed(CarbonInterface $since, int $limit = 20): Collection
    {
        return PanelEvent::query()
            ->where('status', 'failed')
            ->where('created_at', '>=', $since)
            ->latest('id')
            ->limit($limit)
            ->get();
    }
}

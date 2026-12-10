<?php

namespace App\Services;

use App\Models\DeliverabilityCheck;
use App\Models\Website;

/**
 * Runs the mail DNS score on a schedule and keeps the last result per site. A
 * score under 75 raises one alert a day.
 */
class DeliverabilityWatch
{
    public function __construct(
        private readonly Deliverability $checks,
        private readonly Monitor $monitor,
    ) {}

    public function record(Website $website): DeliverabilityCheck
    {
        $report = $this->checks->report($website);

        $row = DeliverabilityCheck::query()->create([
            'website_id' => $website->id,
            'score' => (int) $report['score'],
            'grade' => (string) $report['grade'],
            'checks' => $report['checks'],
            'ptr' => $report['note'],
            'created_at' => now(),
        ]);

        if ($row->score < 75 && $website->user !== null) {
            $this->monitor->notify(
                $website->user,
                'mail_dns',
                'Mail DNS for '.$website->domain.' scores '.$row->score.' ('.$row->grade.'). Open the DNS tools.',
                'warning',
                $website,
            );
        }

        return $row;
    }

    /**
     * @return array{checked: int, low: int}
     */
    public function sweep(): array
    {
        $checked = 0;
        $low = 0;

        Website::query()->chunkById(50, function ($sites) use (&$checked, &$low): void {
            foreach ($sites as $site) {
                $row = $this->record($site);
                $checked++;

                if ($row->score < 75) {
                    $low++;
                }
            }
        });

        DeliverabilityCheck::query()->where('created_at', '<', now()->subDays(30))->delete();

        return ['checked' => $checked, 'low' => $low];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Website $website): array
    {
        $rows = DeliverabilityCheck::query()
            ->where('website_id', $website->id)
            ->orderByDesc('id')
            ->limit(14)
            ->get();

        return [
            'history' => $rows->map(fn (DeliverabilityCheck $row): array => [
                'score' => $row->score,
                'grade' => $row->grade,
                'at' => $row->created_at?->diffForHumans(),
            ])->values(),
            'latest' => $rows->first()?->score,
        ];
    }
}

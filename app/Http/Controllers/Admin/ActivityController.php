<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $filters = $this->filters($request);
        $entries = $this->query($filters)
            ->paginate(40)
            ->withQueryString()
            ->through(fn (ActivityLog $entry): array => [
                'id' => $entry->id,
                'actor' => $entry->actor,
                'action' => $entry->action,
                'description' => $entry->description,
                'createdAt' => $entry->created_at?->format('M j, Y H:i'),
                'timeAgo' => $entry->created_at?->diffForHumans(),
            ]);

        return Inertia::render('admin/Activity', [
            'entries' => $entries->items(),
            'filters' => $filters,
            'actions' => ActivityLog::query()
                ->distinct()
                ->orderBy('action')
                ->pluck('action')
                ->all(),
            'retentionDays' => (int) config('panel.activity.retention_days'),
            'pagination' => [
                'page' => $entries->currentPage(),
                'lastPage' => $entries->lastPage(),
                'total' => $entries->total(),
                'from' => $entries->firstItem(),
                'to' => $entries->lastItem(),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->query($this->filters($request));
        $name = 'activity-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['When', 'Account', 'Action', 'What changed']);

            $query->chunk(500, function ($rows) use ($handle): void {
                foreach ($rows as $entry) {
                    fputcsv($handle, [
                        $entry->created_at?->format('Y-m-d H:i:s'),
                        $entry->actor,
                        $entry->action,
                        $entry->description,
                    ]);
                }
            });

            fclose($handle);
        }, $name, ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array{q: string, action: string, from: string, to: string}
     */
    private function filters(Request $request): array
    {
        return [
            'q' => trim((string) $request->string('q')),
            'action' => trim((string) $request->string('action')),
            'from' => $this->date($request->string('from')->toString()),
            'to' => $this->date($request->string('to')->toString()),
        ];
    }

    private function date(string $value): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
    }

    /**
     * @param  array{q: string, action: string, from: string, to: string}  $filters
     * @return Builder<ActivityLog>
     */
    private function query(array $filters): Builder
    {
        return ActivityLog::query()
            ->when($filters['q'] !== '', fn (Builder $query) => $query->where(
                fn (Builder $inner) => $inner
                    ->where('actor', 'like', '%'.$filters['q'].'%')
                    ->orWhere('description', 'like', '%'.$filters['q'].'%'),
            ))
            ->when($filters['action'] !== '', fn (Builder $query) => $query->where('action', $filters['action']))
            ->when(
                $filters['from'] !== '',
                fn (Builder $query) => $query->where('created_at', '>=', Carbon::parse($filters['from'])->startOfDay()),
            )
            ->when(
                $filters['to'] !== '',
                fn (Builder $query) => $query->where('created_at', '<=', Carbon::parse($filters['to'])->endOfDay()),
            )
            ->latest('id');
    }
}

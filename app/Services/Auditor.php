<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * One trail for reseller and administrator actions. The panel shows the rows;
 * the host task worker keeps its own log.
 */
class Auditor
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function record(User $actor, string $action, ?Model $subject = null, array $meta = []): AuditLog
    {
        return AuditLog::query()->create([
            'user_id' => $subject instanceof User ? $subject->id : ($subject?->getAttribute('user_id') ? (int) $subject->getAttribute('user_id') : $actor->id),
            'actor_id' => $actor->id,
            'action' => $action,
            'subject_type' => $subject === null ? null : class_basename($subject),
            'subject_id' => $subject?->getKey(),
            'meta' => $meta === [] ? null : $meta,
            'ip' => request()->ip(),
            'created_at' => now(),
        ]);
    }

    /**
     * @return Collection<int, AuditLog>
     */
    public function page(User $actor, int $limit = 100): Collection
    {
        return AuditLog::query()
            ->when(! $actor->isAdmin(), fn ($query) => $query->whereIn('user_id', $actor->visibleOwnerIds()))
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(User $actor): array
    {
        return [
            'rows' => $this->page($actor)->map(fn (AuditLog $row): array => [
                'id' => $row->id,
                'action' => $row->action,
                'subject' => trim(($row->subject_type ?? '').' #'.($row->subject_id ?? '')),
                'actor' => $row->actor?->email,
                'ip' => $row->ip,
                'at' => $row->created_at?->diffForHumans(),
            ])->values(),
        ];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A URL that receives a signed JSON copy of panel events.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $url
 * @property string $secret
 * @property array<int, string> $events
 * @property bool $active
 * @property int|null $last_status
 * @property Carbon|null $last_called_at
 */
#[Fillable(['user_id', 'url', 'secret', 'events', 'active', 'last_status', 'last_called_at'])]
class Webhook extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'events' => 'array',
            'active' => 'boolean',
            'last_status' => 'integer',
            'last_called_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, covariant $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function listensTo(string $event): bool
    {
        $events = $this->events ?? [];

        return in_array('*', $events, true) || in_array($event, $events, true);
    }
}

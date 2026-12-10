<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One thing the panel did on a schedule, such as a test restore, a drift
 * check or a mail send. A failed row is what the watch command reports.
 *
 * @property int $id
 * @property string $kind
 * @property string $status
 * @property string|null $message
 * @property array<string, mixed>|null $meta
 * @property Carbon|null $ran_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['kind', 'status', 'message', 'meta', 'ran_at'])]
class PanelEvent extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'ran_at' => 'datetime',
        ];
    }
}

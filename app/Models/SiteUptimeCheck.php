<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One reachability check of one website: the time, the answer and how long it
 * took. A check that never ran leaves no row, so the panel shows nothing.
 *
 * @property int $id
 * @property int $website_id
 * @property Carbon $checked_at
 * @property bool $ok
 * @property int|null $status_code
 * @property int|null $response_ms
 * @property string|null $error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['website_id', 'checked_at', 'ok', 'status_code', 'response_ms', 'error'])]
class SiteUptimeCheck extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'checked_at' => 'datetime',
            'ok' => 'boolean',
            'status_code' => 'integer',
            'response_ms' => 'integer',
        ];
    }
}

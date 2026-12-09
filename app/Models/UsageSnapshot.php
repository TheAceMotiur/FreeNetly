<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $website_id
 * @property Carbon $captured_on
 * @property int $visits
 * @property int $bandwidth_mb
 * @property int $cumulative_mb
 * @property int $disk_mb
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'website_id', 'captured_on', 'visits', 'bandwidth_mb', 'cumulative_mb', 'disk_mb'])]
class UsageSnapshot extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'captured_on' => 'date',
            'visits' => 'integer',
            'bandwidth_mb' => 'integer',
            'cumulative_mb' => 'integer',
            'disk_mb' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Website, covariant $this>
     */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}

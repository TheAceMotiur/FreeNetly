<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A stored mail DNS score, so the panel can show a trend.
 *
 * @property int $id
 * @property int $website_id
 * @property int $score
 * @property string $grade
 * @property array<int, array<string, mixed>>|null $checks
 * @property string|null $ptr
 * @property Carbon|null $created_at
 */
#[Fillable(['website_id', 'score', 'grade', 'checks', 'ptr', 'created_at'])]
class DeliverabilityCheck extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'checks' => 'array',
            'score' => 'integer',
            'created_at' => 'datetime',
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

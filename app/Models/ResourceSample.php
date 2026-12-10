<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['website_id', 'cpu_percent', 'memory_mb', 'disk_mb', 'io_kb', 'sampled_at'])]
class ResourceSample extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'cpu_percent' => 'float',
            'memory_mb' => 'integer',
            'disk_mb' => 'integer',
            'io_kb' => 'integer',
            'sampled_at' => 'datetime',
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

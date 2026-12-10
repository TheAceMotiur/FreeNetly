<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $website_id
 * @property string|null $core_version
 * @property array<int, array<string, mixed>>|null $plugins
 * @property array<int, array<string, mixed>>|null $themes
 * @property array<int, string>|null $issues
 * @property string $status
 */
#[Fillable(['website_id', 'core_version', 'plugins', 'themes', 'issues', 'status', 'checked_at', 'created_at'])]
class WordPressAudit extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $table = 'wordpress_audits';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'plugins' => 'array',
            'themes' => 'array',
            'issues' => 'array',
            'checked_at' => 'datetime',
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

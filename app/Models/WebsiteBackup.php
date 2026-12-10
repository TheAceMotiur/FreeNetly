<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A zip archive of one website folder.
 *
 * @property int $id
 * @property int $website_id
 * @property int|null $user_id
 * @property string $filename
 * @property int $size_bytes
 * @property int $files
 * @property Carbon|null $checked_at
 * @property string|null $check_status
 * @property string|null $check_result
 * @property Carbon|null $created_at
 */
#[Fillable(['website_id', 'user_id', 'filename', 'size_bytes', 'manifest', 'files', 'checked_at', 'check_status', 'check_result'])]
class WebsiteBackup extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'manifest' => 'array',
            'files' => 'integer',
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

    /**
     * @return BelongsTo<User, covariant $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sizeLabel(): string
    {
        $kilobytes = $this->size_bytes / 1024;

        return $kilobytes >= 1024
            ? number_format($kilobytes / 1024, 1).' MB'
            : number_format($kilobytes, 0).' KB';
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $website_id
 * @property int|null $database_id
 * @property string $app
 * @property string|null $version
 * @property string $status
 * @property string|null $admin_url
 * @property string|null $last_error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['website_id', 'database_id', 'app', 'version', 'status', 'admin_url', 'last_error'])]
class AppInstall extends Model
{
    /**
     * @return BelongsTo<Website, covariant $this>
     */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    /**
     * @return BelongsTo<DatabaseInstance, covariant $this>
     */
    public function database(): BelongsTo
    {
        return $this->belongsTo(DatabaseInstance::class, 'database_id');
    }
}

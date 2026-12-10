<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A person who may work on one site without owning the account.
 *
 * @property int $id
 * @property int $website_id
 * @property int $user_id
 * @property string $role
 * @property array<int, string>|null $abilities
 * @property int|null $invited_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['website_id', 'user_id', 'role', 'abilities', 'invited_by'])]
class SiteMember extends Model
{
    public const ROLES = ['developer', 'designer', 'mail', 'dns', 'viewer'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['abilities' => 'array'];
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
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mail settings of one hosted domain, such as a catch-all address.
 *
 * @property int $id
 * @property int $user_id
 * @property string $domain
 * @property string|null $catch_all
 */
#[Fillable(['user_id', 'domain', 'catch_all'])]
class MailDomain extends Model
{
    /**
     * @return BelongsTo<User, covariant $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

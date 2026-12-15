<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'owner_email', 'collection', 'grantee', 'access'])]
class DavShare extends Model
{
    public const COLLECTIONS = ['calendar' => 'Calendar', 'contacts' => 'Contacts'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

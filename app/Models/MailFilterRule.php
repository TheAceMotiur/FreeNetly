<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['website_id', 'user_id', 'kind', 'value'])]
class MailFilterRule extends Model
{
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}

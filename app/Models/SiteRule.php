<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['website_id', 'kind', 'path', 'target', 'code'])]
class SiteRule extends Model
{
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}

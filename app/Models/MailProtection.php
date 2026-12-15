<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['website_id', 'enabled', 'spam_score', 'virus_filter'])]
class MailProtection extends Model
{
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'virus_filter' => 'boolean',
            'spam_score' => 'integer',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function rules(): HasMany
    {
        return $this->hasMany(MailFilterRule::class, 'website_id', 'website_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArticleFeedback extends Model
{
    protected $table = 'article_feedback';

    protected $fillable = [
        'article_id',
        'user_id',
        'helpful',
        'ip',
    ];

    protected function casts(): array
    {
        return [
            'helpful' => 'boolean',
        ];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}

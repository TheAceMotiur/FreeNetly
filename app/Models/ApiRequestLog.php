<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One HTTP call against the panel API, written by the token middleware.
 *
 * @property int $id
 * @property int|null $api_token_id
 * @property int|null $user_id
 * @property string $method
 * @property string $path
 * @property int $status
 * @property string|null $ip
 * @property Carbon $created_at
 */
#[Fillable(['api_token_id', 'user_id', 'method', 'path', 'status', 'ip', 'created_at'])]
class ApiRequestLog extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'status' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ApiToken, covariant $this>
     */
    public function token(): BelongsTo
    {
        return $this->belongsTo(ApiToken::class, 'api_token_id');
    }

    /**
     * @return BelongsTo<User, covariant $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

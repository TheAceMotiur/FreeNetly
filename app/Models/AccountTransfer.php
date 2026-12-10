<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $from_server_id
 * @property int|null $to_server_id
 * @property string $mode
 * @property array<int, string>|null $parts
 * @property array<string, mixed>|null $manifest
 * @property string $status
 * @property Carbon|null $completed_at
 */
#[Fillable(['user_id', 'from_server_id', 'to_server_id', 'mode', 'parts', 'manifest', 'status', 'completed_at'])]
class AccountTransfer extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parts' => 'array',
            'manifest' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, covariant $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Server, covariant $this>
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'to_server_id');
    }
}

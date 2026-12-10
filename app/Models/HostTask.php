<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Host work that the panel prepares now and runs as root later.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $website_id
 * @property int|null $server_id
 * @property string $kind
 * @property string $label
 * @property string $command
 * @property string $status
 * @property string|null $output
 * @property int|null $exit_code
 * @property int $attempts
 * @property Carbon|null $ran_at
 * @property Carbon|null $notified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'website_id',
    'server_id',
    'kind',
    'label',
    'command',
    'status',
    'output',
    'exit_code',
    'attempts',
    'ran_at',
    'notified_at',
])]
class HostTask extends Model
{
    /**
     * @var array<int, string>
     */
    public const KINDS = ['dns', 'mail', 'ssl', 'cron', 'app', 'files', 'backup', 'other'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'exit_code' => 'integer',
            'ran_at' => 'datetime',
            'notified_at' => 'datetime',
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
     * @return BelongsTo<Website, covariant $this>
     */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    /**
     * @return BelongsTo<Server, covariant $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An address that failed too many sign-ins and was stopped for a while.
 *
 * @property int $id
 * @property string $ip
 * @property int $attempts
 * @property Carbon|null $blocked_until
 * @property string|null $reason
 */
#[Fillable(['ip', 'attempts', 'blocked_until', 'reason'])]
class BlockedIp extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'blocked_until' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->blocked_until !== null && $this->blocked_until->isFuture();
    }
}

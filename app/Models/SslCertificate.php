<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $website_id
 * @property string|null $issuer
 * @property string $status
 * @property Carbon|null $expires_at
 * @property string|null $last_error
 * @property string|null $cert_path
 * @property Carbon|null $issued_at
 * @property Carbon|null $requested_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'website_id',
    'issuer',
    'status',
    'expires_at',
    'last_error',
    'cert_path',
    'issued_at',
    'requested_at',
    'alerted_at',
])]
class SslCertificate extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'issued_at' => 'datetime',
            'alerted_at' => 'datetime',
            'requested_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Website, covariant $this>
     */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function daysLeft(): ?int
    {
        return $this->expires_at === null ? null : (int) now()->diffInDays($this->expires_at, false);
    }

    public function needsRenewal(): bool
    {
        return $this->expires_at === null
            || now()->greaterThan($this->expires_at->copy()->subDays((int) config('panel.acme.renew_before_days', 30)));
    }
}

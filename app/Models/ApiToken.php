<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'name', 'token_hash', 'scopes', 'last_used_at'])]
class ApiToken extends Model
{
    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    public function scopeList(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) ($this->scopes ?: 'read,write')))));
    }

    public function canWrite(): bool
    {
        return in_array('write', $this->scopeList(), true);
    }

    public function scopeLabel(): string
    {
        return $this->canWrite() ? 'Read and write' : 'Read only';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The panel keeps only a hash. Return the plain token once for the user.
     *
     * @return array{0: ApiToken, 1: string}
     */
    public static function issue(User $user, string $name, string $scopes = 'read,write'): array
    {
        $plain = 'fn_'.bin2hex(random_bytes(24));
        $scopes = $scopes === 'read' ? 'read' : 'read,write';

        $token = static::create([
            'user_id' => $user->id,
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'scopes' => $scopes,
        ]);

        return [$token, $plain];
    }
}

<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Gives a resource an owner and one rule: an administrator sees every row, a
 * reseller sees its own rows and those of its clients, an account sees its own.
 * Every panel query goes through visibleTo().
 */
trait OwnedByUser
{
    /**
     * @return BelongsTo<User, covariant $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<*>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }

        if ($user->isReseller()) {
            $query->whereIn($query->qualifyColumn('user_id'), $user->visibleOwnerIds());

            return;
        }

        $query->where($query->qualifyColumn('user_id'), $user->id);
    }

    public function isVisibleTo(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $owner = $this->getAttribute('user_id');

        if ((int) $owner === $user->id) {
            return true;
        }

        return $user->isReseller()
            && User::query()->whereKey($owner)->where('parent_id', $user->id)->exists();
    }
}

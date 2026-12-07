<?php

declare(strict_types=1);

namespace App\Domains\Identity\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToOwner
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getOwnerId(): ?int
    {
        $ownerId = $this->getAttribute('user_id');

        return $ownerId !== null ? (int) $ownerId : null;
    }

    public function isOwnedBy(User|int $user): bool
    {
        $ownerId = $this->getOwnerId();
        $candidateId = $user instanceof User ? (int) $user->getKey() : $user;

        return $ownerId !== null && $ownerId === $candidateId;
    }

    /**
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeForOwner(Builder $query, User|int $user): Builder
    {
        $ownerId = $user instanceof User ? (int) $user->getKey() : $user;

        return $query->where($this->qualifyColumn('user_id'), $ownerId);
    }
}

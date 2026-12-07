<?php

declare(strict_types=1);

namespace App\Domains\Identity\Policies;

use App\Domains\Identity\Contracts\OwnedResource;
use App\Models\User;

abstract class OwnedResourcePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, OwnedResource $resource): bool
    {
        return $resource->getOwnerId() !== null && $resource->getOwnerId() === (int) $user->getKey();
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, OwnedResource $resource): bool
    {
        return $resource->getOwnerId() !== null && $resource->getOwnerId() === (int) $user->getKey();
    }

    public function delete(User $user, OwnedResource $resource): bool
    {
        return $resource->getOwnerId() !== null && $resource->getOwnerId() === (int) $user->getKey();
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\Identity\Policies;

use App\Domains\Identity\Contracts\OwnedResource;
use App\Models\User;

final class AuditLogPolicy extends OwnedResourcePolicy
{
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, OwnedResource $resource): bool
    {
        return false;
    }

    public function delete(User $user, OwnedResource $resource): bool
    {
        return false;
    }
}

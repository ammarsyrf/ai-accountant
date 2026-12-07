<?php

declare(strict_types=1);

namespace App\Domains\Identity\Policies;

use App\Models\User;

final class UserPolicy
{
    public function view(User $user, User $target): bool
    {
        return (int) $user->getKey() === (int) $target->getKey();
    }

    public function update(User $user, User $target): bool
    {
        return (int) $user->getKey() === (int) $target->getKey();
    }
}

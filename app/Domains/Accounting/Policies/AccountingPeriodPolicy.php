<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Policies;

use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Policies\OwnedResourcePolicy;
use App\Models\User;

final class AccountingPeriodPolicy extends OwnedResourcePolicy
{
    public function delete(User $user, OwnedResource $resource): bool
    {
        return false;
    }
}

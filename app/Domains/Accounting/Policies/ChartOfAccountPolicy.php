<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Policies;

use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Policies\OwnedResourcePolicy;
use App\Models\User;

final class ChartOfAccountPolicy extends OwnedResourcePolicy
{
    public function delete(User $user, OwnedResource $resource): bool
    {
        if (! $resource instanceof ChartOfAccount || $resource->is_system) {
            return false;
        }

        return parent::delete($user, $resource);
    }
}

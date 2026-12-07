<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Policies;

use App\Domains\Accounting\Enums\JournalStatus;
use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Policies\OwnedResourcePolicy;
use App\Models\User;

final class JournalEntryPolicy extends OwnedResourcePolicy
{
    public function update(User $user, OwnedResource $resource): bool
    {
        if (! $resource instanceof JournalEntry || $resource->status !== JournalStatus::Draft) {
            return false;
        }

        return parent::update($user, $resource);
    }

    public function delete(User $user, OwnedResource $resource): bool
    {
        if (! $resource instanceof JournalEntry || $resource->status !== JournalStatus::Draft) {
            return false;
        }

        return parent::delete($user, $resource);
    }

    public function reverse(User $user, JournalEntry $entry): bool
    {
        return $entry->isOwnedBy($user);
    }
}

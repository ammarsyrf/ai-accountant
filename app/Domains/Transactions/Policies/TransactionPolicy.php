<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Policies;

use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Policies\OwnedResourcePolicy;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;

final class TransactionPolicy extends OwnedResourcePolicy
{
    public function update(User $user, OwnedResource $resource): bool
    {
        if (! $resource instanceof Transaction) {
            return false;
        }

        if (in_array($resource->status, [TransactionStatus::Posted, TransactionStatus::Reversed], true)) {
            return false;
        }

        return parent::update($user, $resource);
    }

    public function delete(User $user, OwnedResource $resource): bool
    {
        return false;
    }

    public function post(User $user, Transaction $transaction): bool
    {
        return $transaction->isOwnedBy($user);
    }

    public function reverse(User $user, Transaction $transaction): bool
    {
        return $transaction->isOwnedBy($user);
    }
}

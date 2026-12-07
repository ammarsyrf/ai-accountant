<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Transactions\Services\TransactionBootstrapper;
use App\Models\User;
use Illuminate\Database\Seeder;

class CategoriesSeeder extends Seeder
{
    public function run(TransactionBootstrapper $bootstrapper): void
    {
        User::query()->each(static function (User $user) use ($bootstrapper): void {
            $bootstrapper->bootstrapOwner($user);
        });
    }
}

<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Models\User;
use Illuminate\Database\Seeder;

class ChartOfAccountsSeeder extends Seeder
{
    public function run(AccountingBootstrapper $bootstrapper): void
    {
        User::query()->each(static function (User $user) use ($bootstrapper): void {
            $bootstrapper->bootstrapOwner($user);
        });
    }
}

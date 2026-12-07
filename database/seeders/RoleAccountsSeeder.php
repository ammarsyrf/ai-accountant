<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Identity\Enums\UserRole;
use App\Domains\Transactions\Services\TransactionBootstrapper;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

final class RoleAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $accountingBootstrapper = app(AccountingBootstrapper::class);
        $transactionBootstrapper = app(TransactionBootstrapper::class);

        $accounts = [
            [
                'name' => 'Superadmin',
                'email' => 'superadmin@ai-accountant.local',
                'role' => UserRole::Superadmin,
                'password' => 'Superadmin123!',
            ],
            [
                'name' => 'Admin',
                'email' => 'admin@ai-accountant.local',
                'role' => UserRole::Admin,
                'password' => 'Admin123!',
            ],
            [
                'name' => 'User',
                'email' => 'user@ai-accountant.local',
                'role' => UserRole::User,
                'password' => 'User123!',
            ],
        ];

        foreach ($accounts as $data) {
            $user = User::query()->updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'role' => $data['role'],
                    'password' => Hash::make($data['password']),
                    'email_verified_at' => now(),
                    'timezone' => 'Asia/Jakarta',
                    'locale' => 'id',
                ],
            );

            $accountingBootstrapper->bootstrapOwner($user);
            $transactionBootstrapper->bootstrapOwner($user);
        }
    }
}

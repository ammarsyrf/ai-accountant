<?php

declare(strict_types=1);

use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Services\TransactionBootstrapper;
use App\Models\User;

it('automatically creates a single default Kas Tunai account on bootstrap and stays idempotent', function (): void {
    $user = User::factory()->create();
    $bootstrapper = app(TransactionBootstrapper::class);

    $bootstrapper->bootstrapOwner($user);
    $bootstrapper->bootstrapOwner($user);

    $cashAccounts = FinancialAccount::query()
        ->forOwner($user)
        ->where('account_type', FinancialAccountType::Cash)
        ->get();

    expect($cashAccounts)->toHaveCount(1);
    expect($cashAccounts->first()->name)->toBe('Kas Tunai');
    expect($cashAccounts->first()->chartOfAccount->code)->toBe('1110');
});

it('creates Kas Tunai for existing users on login and does not duplicate a custom cash account', function (): void {
    $userWithoutCash = User::factory()->create(['password' => 'Secret123!']);

    $this->post('/login', [
        'email' => $userWithoutCash->email,
        'password' => 'Secret123!',
    ])->assertRedirect(route('foundation.status'));

    expect(
        FinancialAccount::query()->forOwner($userWithoutCash)->where('account_type', FinancialAccountType::Cash)->count(),
    )->toBe(1);

    $userWithCustomCash = User::factory()->create(['password' => 'Secret123!']);
    app(AccountingBootstrapper::class)->bootstrapOwner($userWithCustomCash);
    $cashCoaId = ChartOfAccount::query()->forOwner($userWithCustomCash)->where('code', '1110')->value('id');

    FinancialAccount::query()->create([
        'user_id' => $userWithCustomCash->id,
        'chart_of_account_id' => $cashCoaId,
        'name' => 'Dompet Utama',
        'account_type' => FinancialAccountType::Cash,
        'currency_code' => 'IDR',
        'opening_balance' => '50000.00',
        'is_active' => true,
    ]);

    app(TransactionBootstrapper::class)->ensureDefaultCashAccount($userWithCustomCash);

    expect(
        FinancialAccount::query()->forOwner($userWithCustomCash)->where('account_type', FinancialAccountType::Cash)->count(),
    )->toBe(1);
});

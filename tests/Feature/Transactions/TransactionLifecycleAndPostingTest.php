<?php

declare(strict_types=1);

use App\Domains\Accounting\Enums\AccountType;
use App\Domains\Accounting\Enums\JournalStatus;
use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Models\Category;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Domains\Transactions\Services\TransactionBootstrapper;
use App\Models\User;

it('records income, expense, and refund with source traceability and balanced ledger journals', function (): void {
    $owner = User::factory()->create();
    app(TransactionBootstrapper::class)->bootstrapOwner($owner);

    $bank = app(FinancialAccountService::class)->create($owner, [
        'name' => 'Main Bank',
        'account_type' => FinancialAccountType::Bank,
    ]);

    $salaryCat = Category::query()->forOwner($owner)->where('name', 'Salary & Primary Income')->firstOrFail();
    $foodCat = Category::query()->forOwner($owner)->where('name', 'Food & Groceries')->firstOrFail();

    // 1. Income with auto_post
    $income = $this->actingAs($owner)->postJson('/api/v1/transactions', [
        'transaction_type' => 'income',
        'transaction_date' => '2026-12-07',
        'description' => 'Monthly salary',
        'amount' => '10000000.00',
        'financial_account_id' => $bank->id,
        'category_id' => $salaryCat->id,
        'auto_post' => true,
    ])->assertCreated();

    expect($income->json('data.transaction.status'))->toBe('posted')
        ->and($income->json('data.transaction.sources'))->toHaveCount(1)
        ->and($income->json('data.transaction.sources.0.source_type'))->toBe('manual');

    // 2. Expense created unposted, updated, then posted
    $expense = $this->actingAs($owner)->postJson('/api/v1/transactions', [
        'transaction_type' => 'expense',
        'transaction_date' => '2026-12-07',
        'description' => 'Supermarket',
        'amount' => '200000.00',
        'financial_account_id' => $bank->id,
        'category_id' => $foodCat->id,
        'merchant_name' => 'GrandLucky',
        'auto_post' => false,
    ])->assertCreated();

    $expenseId = $expense->json('data.transaction.id');

    $this->actingAs($owner)
        ->patchJson("/api/v1/transactions/{$expenseId}", ['amount' => '250000.00'])
        ->assertOk()
        ->assertJsonPath('data.transaction.amount', '250000.00');

    $this->actingAs($owner)
        ->postJson("/api/v1/transactions/{$expenseId}/post")
        ->assertOk()
        ->assertJsonPath('data.transaction.status', 'posted');

    // Posted transaction cannot be edited or excluded
    $this->actingAs($owner)
        ->patchJson("/api/v1/transactions/{$expenseId}", ['amount' => '1.00'])
        ->assertStatus(422);

    $this->actingAs($owner)
        ->postJson("/api/v1/transactions/{$expenseId}/exclude")
        ->assertStatus(422);

    // 3. Refund
    $this->actingAs($owner)->postJson('/api/v1/transactions', [
        'transaction_type' => 'refund',
        'transaction_date' => '2026-12-07',
        'description' => 'Returned item',
        'amount' => '50000.00',
        'financial_account_id' => $bank->id,
        'category_id' => $foodCat->id,
        'auto_post' => true,
    ])->assertCreated()
        ->assertJsonPath('data.transaction.status', 'posted');

    // Ledger balance = 10,000,000 - 250,000 + 50,000 = 9,800,000.00
    expect(app(FinancialAccountService::class)->computeLedgerBalance($bank)->toDatabaseString())
        ->toBe('9800000.00');
});

it('posts transfers without affecting income or expense accounts', function (): void {
    $owner = User::factory()->create();
    app(TransactionBootstrapper::class)->bootstrapOwner($owner);

    $bank = app(FinancialAccountService::class)->create($owner, [
        'name' => 'Main Bank',
        'account_type' => FinancialAccountType::Bank,
        'opening_balance' => '1000000.00',
        'opening_balance_date' => '2026-12-01',
    ]);

    $ewallet = app(FinancialAccountService::class)->create($owner, [
        'name' => 'GoPay',
        'account_type' => FinancialAccountType::EWallet,
    ]);

    $transfer = $this->actingAs($owner)->postJson('/api/v1/transactions', [
        'transaction_type' => 'transfer',
        'transaction_date' => '2026-12-07',
        'description' => 'Top up GoPay',
        'amount' => '300000.00',
        'financial_account_id' => $bank->id,
        'destination_financial_account_id' => $ewallet->id,
        'auto_post' => true,
    ])->assertCreated();

    $transferId = $transfer->json('data.transaction.id');
    $journal = JournalEntry::query()->where('transaction_id', $transferId)->with('lines.account')->firstOrFail();

    foreach ($journal->lines as $line) {
        expect($line->account->account_type)->not->toBe(AccountType::Income)
            ->and($line->account->account_type)->not->toBe(AccountType::Expense);
    }

    expect(app(FinancialAccountService::class)->computeLedgerBalance($bank)->toDatabaseString())->toBe('700000.00')
        ->and(app(FinancialAccountService::class)->computeLedgerBalance($ewallet)->toDatabaseString())->toBe('300000.00');
});

it('reverses a posted transaction via reversal journal without overwriting original', function (): void {
    $owner = User::factory()->create();
    app(TransactionBootstrapper::class)->bootstrapOwner($owner);

    $bank = app(FinancialAccountService::class)->create($owner, [
        'name' => 'Main Bank',
        'account_type' => FinancialAccountType::Bank,
        'opening_balance' => '500000.00',
        'opening_balance_date' => '2026-12-01',
    ]);

    $txn = $this->actingAs($owner)->postJson('/api/v1/transactions', [
        'transaction_type' => 'expense',
        'transaction_date' => '2026-12-07',
        'description' => 'Wrong expense',
        'amount' => '100000.00',
        'financial_account_id' => $bank->id,
        'auto_post' => true,
    ])->assertCreated();

    $txnId = $txn->json('data.transaction.id');

    $this->actingAs($owner)
        ->postJson("/api/v1/transactions/{$txnId}/reverse", ['reason' => 'Recorded by mistake'])
        ->assertOk()
        ->assertJsonPath('data.transaction.status', 'reversed');

    $journals = JournalEntry::query()->where('transaction_id', $txnId)->get();
    expect($journals)->toHaveCount(1)
        ->and($journals->first()->status)->toBe(JournalStatus::Reversed)
        ->and(app(FinancialAccountService::class)->computeLedgerBalance($bank)->toDatabaseString())->toBe('500000.00');
});

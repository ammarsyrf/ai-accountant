<?php

declare(strict_types=1);

use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Models\User;

it('creates a financial account, masks account number, and posts opening balance journal to ledger', function (): void {
    $owner = User::factory()->create();

    $response = $this->actingAs($owner)->postJson('/api/v1/financial-accounts', [
        'name' => 'BCA Tabungan',
        'account_type' => 'bank',
        'institution' => 'BCA',
        'account_number' => '1234567890',
        'opening_balance' => '2500000.00',
        'opening_balance_date' => '2026-12-01',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.financial_account.account_number_masked', '******7890')
        ->assertJsonPath('data.financial_account.ledger_balance', '2500000.00');

    $account = FinancialAccount::query()->forOwner($owner)->firstOrFail();

    expect(JournalEntry::query()->forOwner($owner)->count())->toBe(1)
        ->and(app(FinancialAccountService::class)->computeLedgerBalance($account)->toDatabaseString())->toBe('2500000.00');
});

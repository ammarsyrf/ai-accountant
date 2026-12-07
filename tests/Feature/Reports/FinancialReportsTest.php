<?php

declare(strict_types=1);

use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;

it('reconciles income statement, balanced balance sheet, cash flow, and historical reports to ledger', function (): void {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    $accounts = app(FinancialAccountService::class);
    $txns = app(TransactionService::class);

    $bank = $accounts->create($owner, [
        'name' => 'BCA Main',
        'account_type' => FinancialAccountType::Bank,
        'opening_balance' => '1000000.00',
        'opening_balance_date' => '2026-12-01',
    ]);

    $wallet = $accounts->create($owner, [
        'name' => 'GoPay',
        'account_type' => FinancialAccountType::EWallet,
        'opening_balance' => '0.00',
    ]);

    // Dec 5: Income 5,000,000 -> Bank
    $txns->createManual($owner, [
        'transaction_type' => TransactionType::Income,
        'transaction_date' => '2026-12-05',
        'description' => 'Consulting Fee',
        'amount' => '5000000.00',
        'financial_account_id' => $bank->id,
        'auto_post' => true,
    ]);

    // Dec 5: Transfer 500,000 Bank -> GoPay (must NOT distort Income Statement)
    $txns->createManual($owner, [
        'transaction_type' => TransactionType::Transfer,
        'transaction_date' => '2026-12-05',
        'description' => 'Topup GoPay',
        'amount' => '500000.00',
        'financial_account_id' => $bank->id,
        'destination_financial_account_id' => $wallet->id,
        'auto_post' => true,
    ]);

    // Dec 10: Expense 1,200,000 from Bank
    $txns->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-10',
        'description' => 'Server Hosting',
        'amount' => '1200000.00',
        'financial_account_id' => $bank->id,
        'auto_post' => true,
    ]);

    // Reproducible historical check as of Dec 5 (before Dec 10 expense)
    $this->actingAs($owner)
        ->getJson('/api/v1/reports/income-statement?from_date=2026-12-01&to_date=2026-12-05')
        ->assertOk()
        ->assertJsonPath('data.total_income', '5000000.00')
        ->assertJsonPath('data.total_expenses', '0.00')
        ->assertJsonPath('data.net_income', '5000000.00');

    $this->actingAs($owner)
        ->getJson('/api/v1/reports/balance-sheet?as_of_date=2026-12-05')
        ->assertOk()
        ->assertJsonPath('data.total_assets', '6000000.00')
        ->assertJsonPath('data.is_balanced', true);

    // Full period through Dec 10
    $this->actingAs($owner)
        ->getJson('/api/v1/reports/dashboard?from_date=2026-12-01&to_date=2026-12-10')
        ->assertOk()
        ->assertJsonPath('data.income_statement.total_income', '5000000.00')
        ->assertJsonPath('data.income_statement.total_expenses', '1200000.00')
        ->assertJsonPath('data.income_statement.net_income', '3800000.00')
        ->assertJsonPath('data.balance_sheet.total_assets', '4800000.00')
        ->assertJsonPath('data.balance_sheet.is_balanced', true)
        ->assertJsonPath('data.cash_flow.closing_cash', '4800000.00');

    $this->actingAs($owner)
        ->getJson('/api/v1/reports/expenses?from_date=2026-12-01&to_date=2026-12-10')
        ->assertOk()
        ->assertJsonPath('data.total_expenses', '1200000.00');

    // Cross-owner isolation: intruder sees zero
    $this->actingAs($intruder)
        ->getJson('/api/v1/reports/income-statement?from_date=2026-12-01&to_date=2026-12-10')
        ->assertOk()
        ->assertJsonPath('data.total_income', '0.00');

    $this->actingAs($owner)
        ->get('/reports')
        ->assertOk();
});

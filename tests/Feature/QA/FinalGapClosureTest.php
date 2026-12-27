<?php

declare(strict_types=1);

use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Accounting\Services\FxRateService;
use App\Domains\Identity\Enums\UserRole;
use App\Domains\Identity\Models\AuditLog;
use App\Domains\Planning\Services\PlanningService;
use App\Domains\Reports\Services\FinancialReportService;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Wealth\Models\Asset;
use App\Domains\Wealth\Services\NetWorthService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

it('aggregates multi-currency income, expenses, budgets, and net worth using historical FX and flags missing rates', function (): void {
    $owner = User::factory()->create([
        'role' => UserRole::User,
        'preferences' => ['base_currency' => 'IDR'],
    ]);

    $fx = app(FxRateService::class);
    // Historical rate on 2026-12-01 (USD 1 = IDR 15,000) and newer rate on 2026-12-20 (USD 1 = IDR 16,000)
    $fx->recordRate('USD', 'IDR', '15000.000000', '2026-12-01', 'manual');
    $fx->recordRate('USD', 'IDR', '16000.000000', '2026-12-20', 'manual');

    // IDR expense
    Transaction::query()->create([
        'user_id' => $owner->id,
        'transaction_type' => TransactionType::Expense,
        'status' => TransactionStatus::Confirmed,
        'transaction_date' => '2026-12-05',
        'description' => 'Kopi Lokal',
        'amount' => '50000.00',
        'currency_code' => 'IDR',
    ]);

    // USD expense on 2026-12-05 -> MUST use 15,000 (not 16,000!)
    Transaction::query()->create([
        'user_id' => $owner->id,
        'transaction_type' => TransactionType::Expense,
        'status' => TransactionStatus::Confirmed,
        'transaction_date' => '2026-12-05',
        'description' => 'Cloud SaaS',
        'amount' => '10.00',
        'currency_code' => 'USD',
    ]);

    // EUR expense with NO FX rate -> MUST be flagged as missing (never silently zeroed!)
    Transaction::query()->create([
        'user_id' => $owner->id,
        'transaction_type' => TransactionType::Expense,
        'status' => TransactionStatus::Confirmed,
        'transaction_date' => '2026-12-05',
        'description' => 'EU Domain',
        'amount' => '20.00',
        'currency_code' => 'EUR',
    ]);

    // Internal transfer MUST be excluded from income/expense summaries
    Transaction::query()->create([
        'user_id' => $owner->id,
        'transaction_type' => TransactionType::Transfer,
        'status' => TransactionStatus::Confirmed,
        'transaction_date' => '2026-12-05',
        'description' => 'Pindah Kantong',
        'amount' => '999000.00',
        'currency_code' => 'IDR',
    ]);

    // 1. FinancialReportService::expenseAnalytics
    $analytics = app(FinancialReportService::class)->expenseAnalytics($owner, '2026-12-01', '2026-12-31');
    expect($analytics['currency'])->toBe('IDR');
    expect($analytics['total_expenses'])->toBe('200000.00'); // 50,000 + (10 * 15,000)
    expect($analytics['is_complete'])->toBeFalse();
    expect($analytics['missing_count'])->toBe(1);
    expect($analytics['unconverted_by_currency'])->toBe(['EUR' => '20.00']);

    // 2. Reports page Inertia prop
    $this->actingAs($owner)
        ->get('/reports?from_date=2026-12-01&to_date=2026-12-31')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('transactionSummary.expenses', '200000.00')
            ->where('transactionSummary.is_complete', false)
            ->where('transactionSummary.missing_count', 1)
            ->where('transactionSummary.unconverted_by_currency.EUR', '20.00')
        );

    // 3. Budget includes confirmed and posted expenses, with historical FX.
    Transaction::query()->create([
        'user_id' => $owner->id,
        'transaction_type' => TransactionType::Expense,
        'status' => TransactionStatus::Posted,
        'transaction_date' => '2026-12-06',
        'description' => 'USD Posted Expense',
        'amount' => '5.00',
        'currency_code' => 'USD',
    ]);
    $budget = app(PlanningService::class)->createBudget($owner, [
        'name' => 'Operasional',
        'start_date' => '2026-12-01',
        'end_date' => '2026-12-31',
        'amount_limit' => '1000000.00',
    ]);
    $formatted = app(PlanningService::class)->formatBudget($owner, $budget);
    expect($formatted['spent_amount'])->toBe('275000.00'); // 50,000 + (10 + 5) * 15,000
    expect($formatted['fx_is_complete'])->toBeFalse();
    expect($formatted['unconverted_by_currency'])->toBe(['EUR' => '20.00']);

    // 4. NetWorthService converts foreign-currency assets at valuation date and flags missing FX
    app(AccountingBootstrapper::class)->bootstrapOwner($owner);
    $assetCoaId = ChartOfAccount::query()->forOwner($owner)->where('code', '1300')->value('id')
        ?? ChartOfAccount::query()->forOwner($owner)->value('id');

    Asset::query()->create([
        'user_id' => $owner->id,
        'chart_of_account_id' => $assetCoaId,
        'name' => 'Tabungan USD',
        'asset_type' => 'investment',
        'valuation_method' => 'manual',
        'currency_code' => 'USD',
        'acquisition_date' => '2026-12-01',
        'acquisition_cost' => '100.00',
        'is_active' => true,
    ]);
    Asset::query()->create([
        'user_id' => $owner->id,
        'chart_of_account_id' => $assetCoaId,
        'name' => 'Aset GBP',
        'asset_type' => 'other',
        'valuation_method' => 'manual',
        'currency_code' => 'GBP',
        'acquisition_date' => '2026-12-01',
        'acquisition_cost' => '50.00',
        'is_active' => true,
    ]);

    $nw = app(NetWorthService::class)->calculateAsOf($owner, CarbonImmutable::parse('2026-12-25', 'UTC'));
    expect($nw['tracked_assets'])->toBe('1600000.00'); // 100 * 16,000 on 2026-12-25
    expect($nw['is_complete'])->toBeFalse();
    expect($nw['missing_count'])->toBe(1);
    expect($nw['unconverted_by_currency'])->toBe(['GBP' => '50.00']);
});

it('enforces safe FX rate authorization in single-owner vs multi-user mode', function (): void {
    // Guest rejected
    $this->post('/accounting/fx-rates', [
        'base_currency' => 'USD',
        'quote_currency' => 'IDR',
        'rate' => '16000',
        'rate_date' => '2026-12-25',
    ])->assertRedirect('/login');

    // Single-owner mode: allowed even with default UserRole::User
    $soloOwner = User::factory()->create(['role' => UserRole::User]);
    $this->actingAs($soloOwner)->post('/accounting/fx-rates', [
        'base_currency' => 'USD',
        'quote_currency' => 'IDR',
        'rate' => '16000',
        'rate_date' => '2026-12-25',
    ])->assertRedirect();

    expect(AuditLog::query()->where('action', 'fx_rate.recorded')->count())->toBe(1);

    // Multi-user mode: regular user is forbidden, admin is allowed
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($soloOwner)->post('/accounting/fx-rates', [
        'base_currency' => 'SGD',
        'quote_currency' => 'IDR',
        'rate' => '12000',
        'rate_date' => '2026-12-25',
    ])->assertForbidden();

    $this->actingAs($admin)->post('/accounting/fx-rates', [
        'base_currency' => 'SGD',
        'quote_currency' => 'IDR',
        'rate' => '12000',
        'rate_date' => '2026-12-25',
    ])->assertRedirect();

    expect(AuditLog::query()->where('action', 'fx_rate.recorded')->count())->toBe(2);
});

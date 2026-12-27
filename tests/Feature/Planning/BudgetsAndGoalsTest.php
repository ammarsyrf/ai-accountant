<?php

declare(strict_types=1);

use App\Domains\Planning\Services\PlanningService;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;
use Carbon\CarbonImmutable;

it('counts confirmed and posted expenses in budgets without counting candidates or another owner', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $budget = app(PlanningService::class)->createBudget($owner, [
        'name' => 'Food', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'amount_limit' => '200000.00',
    ]);

    foreach ([[$owner, TransactionStatus::Posted, '50000.00'], [$owner, TransactionStatus::Confirmed, '25000.00'], [$owner, TransactionStatus::Candidate, '10000.00'], [$other, TransactionStatus::Confirmed, '90000.00']] as [$user, $status, $amount]) {
        Transaction::query()->create([
            'user_id' => $user->id, 'transaction_type' => TransactionType::Expense,
            'status' => $status, 'transaction_date' => '2026-12-27',
            'amount' => $amount, 'currency_code' => 'IDR', 'description' => 'Test expense',
        ]);
    }

    expect(app(PlanningService::class)->formatBudget($owner, $budget))
        ->spent_amount->toBe('75000.00')
        ->remaining_amount->toBe('125000.00');

    $this->travelTo(CarbonImmutable::parse('2026-12-27 12:00:00', 'Asia/Jakarta'));
    $this->actingAs($owner)->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('unpostedTransactionCount', 1));
});

it('tracks budget utilization against posted expenses and manages financial goal progress', function (): void {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    $bank = app(FinancialAccountService::class)->create($owner, [
        'name' => 'Main Bank',
        'account_type' => FinancialAccountType::Bank,
        'opening_balance' => '5000000.00',
        'opening_balance_date' => '2026-12-01',
    ]);

    app(TransactionService::class)->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-05',
        'description' => 'Dining Out',
        'amount' => '850000.00',
        'financial_account_id' => $bank->id,
        'auto_post' => true,
    ]);

    // Budget with 1,000,000 limit and 80% alert threshold -> 85% spent -> is_near_limit = true
    $budgetRes = $this->actingAs($owner)
        ->postJson('/api/v1/budgets', [
            'name' => 'December Expenses',
            'period_type' => 'monthly',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'amount_limit' => '1000000.00',
            'alert_threshold_percent' => 80,
        ])
        ->assertCreated()
        ->assertJsonPath('data.item.spent_amount', '850000.00')
        ->assertJsonPath('data.item.utilization_percent', '85.00')
        ->assertJsonPath('data.item.is_near_limit', true)
        ->assertJsonPath('data.item.is_over_budget', false);

    $budgetId = $budgetRes->json('data.item.id');

    $this->actingAs($intruder)
        ->patchJson("/api/v1/budgets/{$budgetId}", ['amount_limit' => '500000.00'])
        ->assertForbidden();

    // Financial goal -> create at 50%, update to 100% -> auto-completed
    $goalRes = $this->actingAs($owner)
        ->postJson('/api/v1/financial-goals', [
            'name' => 'Emergency Fund',
            'target_amount' => '10000000.00',
            'current_amount' => '5000000.00',
            'target_date' => '2027-06-01',
        ])
        ->assertCreated()
        ->assertJsonPath('data.item.progress_percent', '50.00')
        ->assertJsonPath('data.item.status', 'active');

    $goalId = $goalRes->json('data.item.id');

    $this->actingAs($owner)
        ->patchJson("/api/v1/financial-goals/{$goalId}", ['current_amount' => '10000000.00'])
        ->assertOk()
        ->assertJsonPath('data.item.progress_percent', '100.00')
        ->assertJsonPath('data.item.status', 'completed');

    $this->actingAs($intruder)
        ->patchJson("/api/v1/financial-goals/{$goalId}", ['current_amount' => '0.00'])
        ->assertForbidden();

    $this->actingAs($owner)
        ->get('/planning')
        ->assertOk();
});

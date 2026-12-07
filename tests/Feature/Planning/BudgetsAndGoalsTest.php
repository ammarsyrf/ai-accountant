<?php

declare(strict_types=1);

use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;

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

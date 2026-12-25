<?php

declare(strict_types=1);

namespace App\Domains\Planning\Services;

use App\Domains\Accounting\Exceptions\LedgerException;
use App\Domains\Accounting\Services\FxRateService;
use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Planning\Models\Budget;
use App\Domains\Planning\Models\FinancialGoal;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Category;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;

final class PlanningService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly FxRateService $fx,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function listBudgetsWithProgress(User $owner): array
    {
        $budgets = Budget::query()
            ->with('category')
            ->forOwner($owner)
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        return $budgets->map(fn (Budget $budget): array => $this->formatBudget($owner, $budget))->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createBudget(User $owner, array $data, ?Request $request = null): Budget
    {
        $limit = MoneyDecimal::of((string) $data['amount_limit']);
        if (! $limit->isPositive()) {
            throw new LedgerException('Budget limit must be greater than zero.');
        }

        $startDate = (string) $data['start_date'];
        $endDate = (string) $data['end_date'];
        if ($startDate > $endDate) {
            throw new LedgerException('Budget start_date must not be after end_date.');
        }

        $categoryId = isset($data['category_id']) ? (int) $data['category_id'] : null;
        if ($categoryId !== null) {
            $ownsCategory = Category::query()->forOwner($owner)->whereKey($categoryId)->exists();
            if (! $ownsCategory) {
                throw new LedgerException('Selected category not found.');
            }
        }

        $budget = Budget::query()->create([
            'user_id' => $owner->id,
            'category_id' => $categoryId,
            'name' => trim((string) $data['name']),
            'period_type' => (string) ($data['period_type'] ?? 'monthly'),
            'start_date' => $startDate,
            'end_date' => $endDate,
            'amount_limit' => $limit->toDatabaseString(),
            'currency_code' => (string) config('accountant.base_currency', 'IDR'),
            'alert_threshold_percent' => (int) ($data['alert_threshold_percent'] ?? 80),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $this->audit->record(
            action: 'planning.budget_created',
            actor: $owner,
            auditable: $budget,
            newValues: ['name' => $budget->name, 'amount_limit' => $budget->amount_limit],
            request: $request,
        );

        return $budget->load('category');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateBudget(User $owner, Budget $budget, array $data, ?Request $request = null): Budget
    {
        if (! $budget->isOwnedBy($owner)) {
            throw new LedgerException('You do not own this budget.');
        }

        $updates = [];
        if (isset($data['name'])) {
            $updates['name'] = trim((string) $data['name']);
        }
        if (isset($data['amount_limit'])) {
            $limit = MoneyDecimal::of((string) $data['amount_limit']);
            if (! $limit->isPositive()) {
                throw new LedgerException('Budget limit must be greater than zero.');
            }
            $updates['amount_limit'] = $limit->toDatabaseString();
        }
        if (array_key_exists('is_active', $data)) {
            $updates['is_active'] = (bool) $data['is_active'];
        }
        if (isset($data['alert_threshold_percent'])) {
            $updates['alert_threshold_percent'] = (int) $data['alert_threshold_percent'];
        }

        $budget->forceFill($updates)->save();

        $this->audit->record(
            action: 'planning.budget_updated',
            actor: $owner,
            auditable: $budget,
            newValues: $updates,
            request: $request,
        );

        return $budget->fresh('category') ?? $budget;
    }

    /**
     * @return array<string, mixed>
     */
    public function formatBudget(User $owner, Budget $budget): array
    {
        $query = Transaction::query()
            ->forOwner($owner)
            ->where('transaction_type', TransactionType::Expense)
            ->where('status', TransactionStatus::Posted)
            ->whereBetween('transaction_date', [
                $budget->start_date->toDateString(),
                $budget->end_date->toDateString(),
            ]);

        if ($budget->category_id !== null) {
            $query->where('category_id', $budget->category_id);
        }

        $matchingTransactions = $query->get(['amount', 'currency_code', 'transaction_date']);
        $budgetCurrency = strtoupper((string) ($budget->currency_code ?: $this->fx->resolveBaseCurrency($owner)));
        $agg = $this->fx->aggregateToBase(
            $matchingTransactions->map(static fn (Transaction $txn): array => [
                'amount' => (string) $txn->amount,
                'currency_code' => (string) ($txn->currency_code ?: $budgetCurrency),
                'date' => $txn->transaction_date?->toDateString() ?? $budget->end_date->toDateString(),
            ])->values()->all(),
            $budgetCurrency,
        );

        $spent = MoneyDecimal::of($agg['converted_total']);
        $limit = MoneyDecimal::of((string) $budget->amount_limit);
        $remaining = $limit->minus($spent);

        $utilization = BigDecimal::of($spent->toDatabaseString())
            ->multipliedBy('100')
            ->dividedBy($limit->toDatabaseString(), 2, RoundingMode::HalfUp);

        $isOver = $spent->compareTo($limit) > 0;
        $isNear = $utilization->compareTo((string) $budget->alert_threshold_percent) >= 0;

        return [
            'id' => $budget->id,
            'category_id' => $budget->category_id,
            'category_name' => $budget->category?->name,
            'name' => $budget->name,
            'period_type' => $budget->period_type,
            'start_date' => $budget->start_date->toDateString(),
            'end_date' => $budget->end_date->toDateString(),
            'amount_limit' => $limit->toDatabaseString(),
            'spent_amount' => $spent->toDatabaseString(),
            'remaining_amount' => $remaining->toDatabaseString(),
            'utilization_percent' => (string) $utilization,
            'alert_threshold_percent' => $budget->alert_threshold_percent,
            'is_over_budget' => $isOver,
            'is_near_limit' => $isNear,
            'currency_code' => $budgetCurrency,
            'fx_is_complete' => $agg['is_complete'],
            'fx_missing_count' => $agg['missing_count'],
            'unconverted_by_currency' => $agg['unconverted_by_currency'],
            'is_active' => $budget->is_active,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listGoalsWithProgress(User $owner): array
    {
        return FinancialGoal::query()
            ->forOwner($owner)
            ->orderByDesc('id')
            ->get()
            ->map(fn (FinancialGoal $goal): array => $this->formatGoal($goal))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createGoal(User $owner, array $data, ?Request $request = null): FinancialGoal
    {
        $target = MoneyDecimal::of((string) $data['target_amount']);
        if (! $target->isPositive()) {
            throw new LedgerException('Goal target_amount must be greater than zero.');
        }

        $current = isset($data['current_amount']) && trim((string) $data['current_amount']) !== ''
            ? MoneyDecimal::of((string) $data['current_amount'])
            : MoneyDecimal::zero();
        if ($current->isNegative()) {
            throw new LedgerException('Goal current_amount cannot be negative.');
        }

        $linkedAccountId = isset($data['linked_financial_account_id']) ? (int) $data['linked_financial_account_id'] : null;
        if ($linkedAccountId !== null) {
            $ownsAccount = FinancialAccount::query()->forOwner($owner)->whereKey($linkedAccountId)->exists();
            if (! $ownsAccount) {
                throw new LedgerException('Selected financial account not found.');
            }
        }

        $status = $current->compareTo($target) >= 0 ? 'completed' : 'active';

        $goal = FinancialGoal::query()->create([
            'user_id' => $owner->id,
            'linked_financial_account_id' => $linkedAccountId,
            'name' => trim((string) $data['name']),
            'target_amount' => $target->toDatabaseString(),
            'current_amount' => $current->toDatabaseString(),
            'currency_code' => (string) config('accountant.base_currency', 'IDR'),
            'target_date' => $data['target_date'] ?? null,
            'status' => $status,
            'notes' => $data['notes'] ?? null,
        ]);

        $this->audit->record(
            action: 'planning.goal_created',
            actor: $owner,
            auditable: $goal,
            newValues: ['name' => $goal->name, 'target_amount' => $goal->target_amount],
            request: $request,
        );

        return $goal;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateGoal(User $owner, FinancialGoal $goal, array $data, ?Request $request = null): FinancialGoal
    {
        if (! $goal->isOwnedBy($owner)) {
            throw new LedgerException('You do not own this financial goal.');
        }

        $updates = [];
        if (isset($data['current_amount'])) {
            $current = MoneyDecimal::of((string) $data['current_amount']);
            if ($current->isNegative()) {
                throw new LedgerException('Goal current_amount cannot be negative.');
            }
            $updates['current_amount'] = $current->toDatabaseString();
            $target = MoneyDecimal::of((string) ($data['target_amount'] ?? $goal->target_amount));
            if ($current->compareTo($target) >= 0) {
                $updates['status'] = 'completed';
            }
        }

        if (isset($data['target_amount'])) {
            $target = MoneyDecimal::of((string) $data['target_amount']);
            if (! $target->isPositive()) {
                throw new LedgerException('Goal target_amount must be greater than zero.');
            }
            $updates['target_amount'] = $target->toDatabaseString();
        }

        if (isset($data['status'])) {
            $updates['status'] = (string) $data['status'];
        }

        $goal->forceFill($updates)->save();

        $this->audit->record(
            action: 'planning.goal_updated',
            actor: $owner,
            auditable: $goal,
            newValues: $updates,
            request: $request,
        );

        return $goal->fresh() ?? $goal;
    }

    /**
     * @return array<string, mixed>
     */
    public function formatGoal(FinancialGoal $goal): array
    {
        $target = MoneyDecimal::of((string) $goal->target_amount);
        $current = MoneyDecimal::of((string) $goal->current_amount);
        $remaining = $target->minus($current);
        $progress = BigDecimal::of($current->toDatabaseString())
            ->multipliedBy('100')
            ->dividedBy($target->toDatabaseString(), 2, RoundingMode::HalfUp);

        return [
            'id' => $goal->id,
            'linked_financial_account_id' => $goal->linked_financial_account_id,
            'name' => $goal->name,
            'target_amount' => $target->toDatabaseString(),
            'current_amount' => $current->toDatabaseString(),
            'remaining_amount' => $remaining->isNegative() ? '0.00' : $remaining->toDatabaseString(),
            'progress_percent' => (string) $progress,
            'currency_code' => $goal->currency_code,
            'target_date' => $goal->target_date?->toDateString(),
            'status' => $goal->status,
            'notes' => $goal->notes,
        ];
    }
}

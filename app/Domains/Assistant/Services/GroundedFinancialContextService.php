<?php

declare(strict_types=1);

namespace App\Domains\Assistant\Services;

use App\Domains\Planning\Services\PlanningService;
use App\Domains\Reports\Services\FinancialReportService;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;

final class GroundedFinancialContextService
{
    public function __construct(
        private readonly FinancialReportService $reports,
        private readonly PlanningService $planning,
    ) {}

    /**
     * @return array{
     *     snapshot: array<string, mixed>,
     *     citations: list<array{type: string, id: string|int, label: string, value: string}>
     * }
     */
    public function gather(User $owner, string $fromDate, string $toDate): array
    {
        $dashboard = $this->reports->dashboard($owner, $fromDate, $toDate);
        $expenses = $this->reports->expenseAnalytics($owner, $fromDate, $toDate);
        $budgets = $this->planning->listBudgetsWithProgress($owner);
        $goals = $this->planning->listGoalsWithProgress($owner);

        $recentTransactions = Transaction::query()
            ->with('category')
            ->forOwner($owner)
            ->where('status', TransactionStatus::Posted)
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $currency = (string) ($dashboard['income_statement']['currency'] ?? 'IDR');

        $citations = [
            [
                'type' => 'report',
                'id' => "income-statement:{$fromDate}:{$toDate}",
                'label' => "Income Statement ({$fromDate} to {$toDate})",
                'value' => "Income {$currency} {$dashboard['income_statement']['total_income']}, Expenses {$currency} {$dashboard['income_statement']['total_expenses']}, Net {$currency} {$dashboard['income_statement']['net_income']}",
            ],
            [
                'type' => 'report',
                'id' => "balance-sheet:{$toDate}",
                'label' => "Balance Sheet (as of {$toDate})",
                'value' => "Assets {$currency} {$dashboard['balance_sheet']['total_assets']}, Liabilities {$currency} {$dashboard['balance_sheet']['total_liabilities']}, Equity {$currency} {$dashboard['balance_sheet']['total_equity']}",
            ],
            [
                'type' => 'report',
                'id' => "net-worth:{$toDate}",
                'label' => "Net Worth (as of {$toDate})",
                'value' => "{$dashboard['net_worth']['currency_code']} {$dashboard['net_worth']['net_worth']}",
            ],
        ];

        $txnList = [];
        foreach ($recentTransactions as $txn) {
            $amt = (string) ($txn->base_amount ?? $txn->amount);
            $txnList[] = [
                'id' => $txn->id,
                'date' => $txn->transaction_date?->toDateString(),
                'type' => $txn->transaction_type->value,
                'description' => $txn->description,
                'amount' => $amt,
                'currency' => $txn->currency_code,
                'category' => $txn->category?->name,
            ];
            $citations[] = [
                'type' => 'transaction',
                'id' => $txn->id,
                'label' => "Transaction #{$txn->id}: {$txn->description} ({$txn->transaction_date?->toDateString()})",
                'value' => "{$txn->currency_code} {$amt}",
            ];
        }

        foreach ($budgets as $budget) {
            $citations[] = [
                'type' => 'budget',
                'id' => $budget['id'],
                'label' => "Budget #{$budget['id']}: {$budget['name']}",
                'value' => "Spent {$budget['spent_amount']} / {$budget['amount_limit']} ({$budget['utilization_percent']}%)",
            ];
        }

        foreach ($goals as $goal) {
            $citations[] = [
                'type' => 'goal',
                'id' => $goal['id'],
                'label' => "Goal #{$goal['id']}: {$goal['name']}",
                'value' => "{$goal['current_amount']} / {$goal['target_amount']} ({$goal['progress_percent']}%)",
            ];
        }

        return [
            'snapshot' => [
                'period' => ['from_date' => $fromDate, 'to_date' => $toDate],
                'currency' => $currency,
                'income_statement' => $dashboard['income_statement'],
                'balance_sheet' => $dashboard['balance_sheet'],
                'cash_flow' => $dashboard['cash_flow'],
                'net_worth' => $dashboard['net_worth'],
                'expenses_by_category' => $expenses['categories'],
                'budgets' => $budgets,
                'financial_goals' => $goals,
                'recent_posted_transactions' => $txnList,
            ],
            'citations' => $citations,
        ];
    }
}

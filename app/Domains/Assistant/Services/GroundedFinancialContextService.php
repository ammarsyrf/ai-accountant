<?php

declare(strict_types=1);

namespace App\Domains\Assistant\Services;

use App\Domains\Planning\Services\PlanningService;
use App\Domains\Planning\Services\RecurringBillService;
use App\Domains\Reconciliation\Services\AnomalyDetectionService;
use App\Domains\Reports\Services\FinancialReportService;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;

final class GroundedFinancialContextService
{
    public function __construct(
        private readonly FinancialReportService $reports,
        private readonly PlanningService $planning,
        private readonly RecurringBillService $recurringBills,
        private readonly AnomalyDetectionService $anomalies,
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
        $prevStart = CarbonImmutable::parse($fromDate, 'UTC')->subMonthNoOverflow()->startOfMonth()->toDateString();
        $prevEnd = CarbonImmutable::parse($fromDate, 'UTC')->subMonthNoOverflow()->endOfMonth()->toDateString();
        $prevExpenses = $this->reports->expenseAnalytics($owner, $prevStart, $prevEnd);
        $budgets = $this->planning->listBudgetsWithProgress($owner);
        $goals = $this->planning->listGoalsWithProgress($owner);
        $upcomingBills = $this->recurringBills->upcomingForOwner($owner, 14)->take(10)->values()->all();
        $overdueBills = $this->recurringBills->overdueForOwner($owner)->take(10)->values()->all();
        $detectedAnomalies = array_slice($this->anomalies->detectForOwner($owner), 0, 10);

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
            $safeDescription = self::redactText((string) $txn->description);
            $txnList[] = [
                'id' => $txn->id,
                'date' => $txn->transaction_date?->toDateString(),
                'type' => $txn->transaction_type->value,
                'description' => $safeDescription,
                'amount' => $amt,
                'currency' => $txn->currency_code,
                'category' => $txn->category?->name,
            ];
            $citations[] = [
                'type' => 'transaction',
                'id' => $txn->id,
                'label' => "Transaction #{$txn->id}: {$safeDescription} ({$txn->transaction_date?->toDateString()})",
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

        $unpostedCount = Transaction::query()
            ->forOwner($owner)
            ->where('status', TransactionStatus::Confirmed)
            ->whereDate('transaction_date', '<=', $toDate)
            ->count();

        $fxMissingCount = (int) ($expenses['missing_count'] ?? 0) + (int) ($dashboard['net_worth']['missing_count'] ?? 0);
        $unconverted = [];
        foreach ([$expenses['unconverted_by_currency'] ?? [], $dashboard['net_worth']['unconverted_by_currency'] ?? []] as $bucket) {
            foreach ($bucket as $cur => $amt) {
                $unconverted[$cur] = bcadd($unconverted[$cur] ?? '0.00', (string) $amt, 2);
            }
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
                'previous_period_expenses' => [
                    'from_date' => $prevStart,
                    'to_date' => $prevEnd,
                    'total_expenses' => $prevExpenses['total_expenses'],
                ],
                'budgets' => $budgets,
                'financial_goals' => $goals,
                'upcoming_bills' => $upcomingBills,
                'overdue_bills' => $overdueBills,
                'anomalies' => $detectedAnomalies,
                'data_limitations' => [
                    'unposted_transaction_count' => $unpostedCount,
                    'fx_missing_count' => $fxMissingCount,
                    'unconverted_by_currency' => $unconverted,
                ],
                'recent_posted_transactions' => $txnList,
            ],
            'citations' => $citations,
        ];
    }

    public static function redactText(string $text): string
    {
        $patterns = [
            '/(sk-[a-zA-Z0-9_\-]{12,})/' => '[REDACTED_KEY]',
            '/(AIza[0-9A-Za-z\-_]{20,})/' => '[REDACTED_KEY]',
            '/(ya29\.[0-9A-Za-z\-_]+)/' => '[REDACTED_TOKEN]',
            '/\b\d{12,19}\b/' => '[REDACTED_NUMBER]',
        ];

        return (string) preg_replace(array_keys($patterns), array_values($patterns), $text);
    }
}

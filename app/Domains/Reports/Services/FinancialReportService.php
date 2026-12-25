<?php

declare(strict_types=1);

namespace App\Domains\Reports\Services;

use App\Domains\Accounting\Enums\AccountType;
use App\Domains\Accounting\Enums\JournalStatus;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Models\JournalLine;
use App\Domains\Accounting\Services\FxRateService;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Wealth\Services\NetWorthService;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Carbon\CarbonImmutable;

final class FinancialReportService
{
    public function __construct(
        private readonly NetWorthService $netWorthService,
        private readonly FxRateService $fx,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function dashboard(User $owner, string $fromDate, string $toDate): array
    {
        return [
            'period' => ['from_date' => $fromDate, 'to_date' => $toDate],
            'income_statement' => $this->incomeStatement($owner, $fromDate, $toDate),
            'balance_sheet' => $this->balanceSheet($owner, $toDate),
            'cash_flow' => $this->cashFlow($owner, $fromDate, $toDate),
            'net_worth' => $this->netWorthService->calculateAsOf($owner, CarbonImmutable::parse($toDate, 'UTC')),
        ];
    }

    /**
     * @return array{
     *     from_date: string,
     *     to_date: string,
     *     currency: string,
     *     income_accounts: list<array{code: string, name: string, amount: string}>,
     *     expense_accounts: list<array{code: string, name: string, amount: string}>,
     *     total_income: string,
     *     total_expenses: string,
     *     net_income: string
     * }
     */
    public function incomeStatement(User $owner, string $fromDate, string $toDate): array
    {
        $rows = JournalLine::query()
            ->selectRaw('chart_of_accounts.code as code, chart_of_accounts.name as name, chart_of_accounts.account_type as account_type, COALESCE(SUM(journal_lines.debit), 0) as total_debit, COALESCE(SUM(journal_lines.credit), 0) as total_credit')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_lines.chart_of_account_id')
            ->where('journal_entries.user_id', $owner->id)
            ->where('journal_entries.status', JournalStatus::Posted->value)
            ->whereBetween('journal_entries.entry_date', [$fromDate, $toDate])
            ->whereIn('chart_of_accounts.account_type', [AccountType::Income->value, AccountType::Expense->value])
            ->groupBy('chart_of_accounts.id', 'chart_of_accounts.code', 'chart_of_accounts.name', 'chart_of_accounts.account_type')
            ->orderBy('chart_of_accounts.code')
            ->get();

        $incomeAccounts = [];
        $expenseAccounts = [];
        $totalIncome = MoneyDecimal::zero();
        $totalExpenses = MoneyDecimal::zero();

        foreach ($rows as $row) {
            $debit = MoneyDecimal::of((string) $row->total_debit);
            $credit = MoneyDecimal::of((string) $row->total_credit);

            if ($row->account_type === AccountType::Income->value) {
                $balance = $credit->minus($debit);
                if (! $balance->isZero()) {
                    $incomeAccounts[] = [
                        'code' => (string) $row->code,
                        'name' => (string) $row->name,
                        'amount' => $balance->toDatabaseString(),
                    ];
                    $totalIncome = $totalIncome->plus($balance);
                }
            } else {
                $balance = $debit->minus($credit);
                if (! $balance->isZero()) {
                    $expenseAccounts[] = [
                        'code' => (string) $row->code,
                        'name' => (string) $row->name,
                        'amount' => $balance->toDatabaseString(),
                    ];
                    $totalExpenses = $totalExpenses->plus($balance);
                }
            }
        }

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'currency' => (string) config('accountant.base_currency', 'IDR'),
            'income_accounts' => $incomeAccounts,
            'expense_accounts' => $expenseAccounts,
            'total_income' => $totalIncome->toDatabaseString(),
            'total_expenses' => $totalExpenses->toDatabaseString(),
            'net_income' => $totalIncome->minus($totalExpenses)->toDatabaseString(),
        ];
    }

    /**
     * @return array{
     *     as_of_date: string,
     *     currency: string,
     *     assets: list<array{code: string, name: string, amount: string}>,
     *     liabilities: list<array{code: string, name: string, amount: string}>,
     *     equity: list<array{code: string, name: string, amount: string}>,
     *     retained_earnings: string,
     *     total_assets: string,
     *     total_liabilities: string,
     *     total_equity: string,
     *     is_balanced: bool
     * }
     */
    public function balanceSheet(User $owner, string $asOfDate): array
    {
        $rows = JournalLine::query()
            ->selectRaw('chart_of_accounts.code as code, chart_of_accounts.name as name, chart_of_accounts.account_type as account_type, COALESCE(SUM(journal_lines.debit), 0) as total_debit, COALESCE(SUM(journal_lines.credit), 0) as total_credit')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_lines.chart_of_account_id')
            ->where('journal_entries.user_id', $owner->id)
            ->where('journal_entries.status', JournalStatus::Posted->value)
            ->where('journal_entries.entry_date', '<=', $asOfDate)
            ->groupBy('chart_of_accounts.id', 'chart_of_accounts.code', 'chart_of_accounts.name', 'chart_of_accounts.account_type')
            ->orderBy('chart_of_accounts.code')
            ->get();

        $assets = [];
        $liabilities = [];
        $equity = [];
        $totalAssets = MoneyDecimal::zero();
        $totalLiabilities = MoneyDecimal::zero();
        $totalEquityAccounts = MoneyDecimal::zero();
        $totalIncome = MoneyDecimal::zero();
        $totalExpenses = MoneyDecimal::zero();

        foreach ($rows as $row) {
            $debit = MoneyDecimal::of((string) $row->total_debit);
            $credit = MoneyDecimal::of((string) $row->total_credit);

            match ($row->account_type) {
                AccountType::Asset->value => (function () use ($row, $debit, $credit, &$assets, &$totalAssets): void {
                    $bal = $debit->minus($credit);
                    if (! $bal->isZero()) {
                        $assets[] = ['code' => (string) $row->code, 'name' => (string) $row->name, 'amount' => $bal->toDatabaseString()];
                        $totalAssets = $totalAssets->plus($bal);
                    }
                })(),
                AccountType::Liability->value => (function () use ($row, $debit, $credit, &$liabilities, &$totalLiabilities): void {
                    $bal = $credit->minus($debit);
                    if (! $bal->isZero()) {
                        $liabilities[] = ['code' => (string) $row->code, 'name' => (string) $row->name, 'amount' => $bal->toDatabaseString()];
                        $totalLiabilities = $totalLiabilities->plus($bal);
                    }
                })(),
                AccountType::Equity->value => (function () use ($row, $debit, $credit, &$equity, &$totalEquityAccounts): void {
                    $bal = $credit->minus($debit);
                    if (! $bal->isZero()) {
                        $equity[] = ['code' => (string) $row->code, 'name' => (string) $row->name, 'amount' => $bal->toDatabaseString()];
                        $totalEquityAccounts = $totalEquityAccounts->plus($bal);
                    }
                })(),
                AccountType::Income->value => $totalIncome = $totalIncome->plus($credit->minus($debit)),
                AccountType::Expense->value => $totalExpenses = $totalExpenses->plus($debit->minus($credit)),
                default => null,
            };
        }

        $retainedEarnings = $totalIncome->minus($totalExpenses);
        $totalEquity = $totalEquityAccounts->plus($retainedEarnings);

        return [
            'as_of_date' => $asOfDate,
            'currency' => (string) config('accountant.base_currency', 'IDR'),
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'retained_earnings' => $retainedEarnings->toDatabaseString(),
            'total_assets' => $totalAssets->toDatabaseString(),
            'total_liabilities' => $totalLiabilities->toDatabaseString(),
            'total_equity' => $totalEquity->toDatabaseString(),
            'is_balanced' => $totalAssets->equals($totalLiabilities->plus($totalEquity)),
        ];
    }

    /**
     * @return array{
     *     from_date: string,
     *     to_date: string,
     *     currency: string,
     *     opening_cash: string,
     *     inflows: string,
     *     outflows: string,
     *     net_cash_flow: string,
     *     closing_cash: string
     * }
     */
    public function cashFlow(User $owner, string $fromDate, string $toDate): array
    {
        $cashCoaIds = $this->resolveCashCoaIds($owner);
        if ($cashCoaIds === []) {
            return [
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'currency' => (string) config('accountant.base_currency', 'IDR'),
                'opening_cash' => '0.00',
                'inflows' => '0.00',
                'outflows' => '0.00',
                'net_cash_flow' => '0.00',
                'closing_cash' => '0.00',
            ];
        }

        $priorRow = JournalLine::query()
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as total_debit, COALESCE(SUM(journal_lines.credit), 0) as total_credit')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.user_id', $owner->id)
            ->where('journal_entries.status', JournalStatus::Posted->value)
            ->where('journal_entries.entry_date', '<', $fromDate)
            ->whereIn('journal_lines.chart_of_account_id', $cashCoaIds)
            ->first();

        $openingCash = MoneyDecimal::of((string) ($priorRow->total_debit ?? '0.00'))
            ->minus(MoneyDecimal::of((string) ($priorRow->total_credit ?? '0.00')));

        $periodRow = JournalLine::query()
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as total_debit, COALESCE(SUM(journal_lines.credit), 0) as total_credit')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.user_id', $owner->id)
            ->where('journal_entries.status', JournalStatus::Posted->value)
            ->whereBetween('journal_entries.entry_date', [$fromDate, $toDate])
            ->whereIn('journal_lines.chart_of_account_id', $cashCoaIds)
            ->first();

        $inflows = MoneyDecimal::of((string) ($periodRow->total_debit ?? '0.00'));
        $outflows = MoneyDecimal::of((string) ($periodRow->total_credit ?? '0.00'));
        $netCashFlow = $inflows->minus($outflows);
        $closingCash = $openingCash->plus($netCashFlow);

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'currency' => (string) config('accountant.base_currency', 'IDR'),
            'opening_cash' => $openingCash->toDatabaseString(),
            'inflows' => $inflows->toDatabaseString(),
            'outflows' => $outflows->toDatabaseString(),
            'net_cash_flow' => $netCashFlow->toDatabaseString(),
            'closing_cash' => $closingCash->toDatabaseString(),
        ];
    }

    /**
     * @return array{
     *     from_date: string,
     *     to_date: string,
     *     currency: string,
     *     total_expenses: string,
     *     is_complete: bool,
     *     missing_count: int,
     *     unconverted_by_currency: array<string, string>,
     *     categories: list<array{category_name: string, total: string, count: int}>
     * }
     */
    public function expenseAnalytics(User $owner, string $fromDate, string $toDate): array
    {
        $baseCurrency = $this->fx->resolveBaseCurrency($owner);
        $rows = Transaction::query()
            ->with('category')
            ->forOwner($owner)
            ->where('transaction_type', TransactionType::Expense)
            ->counted()
            ->whereBetween('transaction_date', [$fromDate, $toDate])
            ->get();

        $groupedItems = [];
        $allItems = [];

        foreach ($rows as $txn) {
            $key = $txn->category?->name ?? 'Uncategorized';
            $item = [
                'amount' => (string) ($txn->amount ?? '0.00'),
                'currency_code' => (string) ($txn->currency_code ?: $baseCurrency),
                'date' => $txn->transaction_date?->toDateString() ?? $toDate,
            ];
            $groupedItems[$key][] = $item;
            $allItems[] = $item;
        }

        $totalAgg = $this->fx->aggregateToBase($allItems, $baseCurrency);
        $categories = [];
        foreach ($groupedItems as $name => $items) {
            $catAgg = $this->fx->aggregateToBase($items, $baseCurrency);
            $categories[] = [
                'category_name' => $name,
                'total' => $catAgg['converted_total'],
                'count' => count($items),
            ];
        }

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'currency' => $baseCurrency,
            'total_expenses' => $totalAgg['converted_total'],
            'is_complete' => $totalAgg['is_complete'],
            'missing_count' => $totalAgg['missing_count'],
            'unconverted_by_currency' => $totalAgg['unconverted_by_currency'],
            'categories' => $categories,
        ];
    }

    /**
     * Daily spending series for the dashboard trend, computed straight from
     * transactions so it works before any ledger posting exists.
     *
     * @return list<array{date: string, total: string}>
     */
    public function dailySpending(User $owner, string $fromDate, string $toDate): array
    {
        $baseCurrency = $this->fx->resolveBaseCurrency($owner);
        $rows = Transaction::query()
            ->forOwner($owner)
            ->where('transaction_type', TransactionType::Expense)
            ->counted()
            ->whereBetween('transaction_date', [$fromDate, $toDate])
            ->orderBy('transaction_date')
            ->get(['transaction_date', 'amount', 'currency_code']);

        $byDate = [];
        foreach ($rows as $txn) {
            $date = $txn->transaction_date?->toDateString() ?? $toDate;
            $byDate[$date][] = [
                'amount' => (string) ($txn->amount ?? '0.00'),
                'currency_code' => (string) ($txn->currency_code ?: $baseCurrency),
                'date' => $date,
            ];
        }

        $series = [];
        foreach ($byDate as $date => $items) {
            $agg = $this->fx->aggregateToBase($items, $baseCurrency);
            $series[] = [
                'date' => $date,
                'total' => $agg['converted_total'],
            ];
        }

        return $series;
    }

    /**
     * @return list<int>
     */
    private function resolveCashCoaIds(User $owner): array
    {
        $linkedIds = FinancialAccount::query()
            ->forOwner($owner)
            ->pluck('chart_of_account_id');

        $defaultCashIds = ChartOfAccount::query()
            ->forOwner($owner)
            ->where('account_type', AccountType::Asset->value)
            ->where(function ($q): void {
                $q->where('code', 'like', '10%')
                    ->orWhere('code', 'like', '11%');
            })
            ->pluck('id');

        return $linkedIds->merge($defaultCashIds)->unique()->map(static fn ($id): int => (int) $id)->values()->all();
    }
}

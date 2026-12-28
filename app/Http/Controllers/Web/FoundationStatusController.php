<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domains\Accounting\Services\FxRateService;
use App\Domains\Identity\Models\AuditLog;
use App\Domains\Planning\Services\ManualBillService;
use App\Domains\Planning\Services\RecurringBillService;
use App\Domains\Reconciliation\Enums\ReconciliationMatchStatus;
use App\Domains\Reconciliation\Models\ReconciliationMatch;
use App\Domains\Reports\Services\FinancialReportService;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Wealth\Services\NetWorthService;
use App\Http\Controllers\Controller;
use App\Http\Resources\Identity\AuditLogResource;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class FoundationStatusController extends Controller
{
    public function __invoke(
        Request $request,
        FinancialReportService $reports,
        NetWorthService $netWorth,
        FxRateService $fx,
        RecurringBillService $bills,
        ManualBillService $manualBills,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $baseCurrency = $fx->resolveBaseCurrency($user);

        $period = (string) $request->query('period', 'month');
        $today = now('Asia/Jakarta')->copy();
        $toDate = $today->toDateString();
        $fromDate = match ($period) {
            '30d' => $today->copy()->subDays(30)->toDateString(),
            '3m' => $today->copy()->subMonths(3)->toDateString(),
            '6m' => $today->copy()->subMonths(6)->toDateString(),
            'ytd' => $today->copy()->startOfYear()->toDateString(),
            '1y' => $today->copy()->subYear()->toDateString(),
            'all' => '2000-01-01',
            default => $today->copy()->startOfMonth()->toDateString(),
        };

        $recentAuditLogs = AuditLog::query()
            ->forOwner($user)
            ->latest('id')
            ->limit(5)
            ->get();

        $recentTransactions = Transaction::query()
            ->with(['category', 'merchant', 'financialAccount'])
            ->forOwner($user)
            ->whereBetween('transaction_date', [$fromDate, $toDate])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        $postedExpenses = Transaction::query()
            ->with('merchant')
            ->forOwner($user)
            ->whereIn('transaction_type', [TransactionType::Expense, TransactionType::Fee])
            ->counted()
            ->whereBetween('transaction_date', [$fromDate, $toDate])
            ->get();

        $merchantItems = [];
        $merchantLabels = [];
        $merchantCounts = [];
        foreach ($postedExpenses as $txn) {
            $rawName = trim((string) ($txn->merchant?->name ?? $txn->description));
            if ($rawName === '') {
                continue;
            }
            $key = mb_strtolower($rawName);
            $merchantLabels[$key] ??= $rawName;
            $merchantItems[$key][] = [
                'amount' => (string) ($txn->amount ?? '0.00'),
                'currency_code' => (string) ($txn->currency_code ?: $baseCurrency),
                'date' => $txn->transaction_date?->toDateString() ?? $toDate,
            ];
            $merchantCounts[$key] = ($merchantCounts[$key] ?? 0) + 1;
        }

        $merchantTotals = [];
        foreach ($merchantItems as $key => $items) {
            $agg = $fx->aggregateToBase($items, $baseCurrency);
            $merchantTotals[$key] = MoneyDecimal::of($agg['converted_total']);
        }

        uasort($merchantTotals, static fn (MoneyDecimal $a, MoneyDecimal $b): int => $b->compareTo($a));
        $topMerchants = [];
        foreach (array_slice($merchantTotals, 0, 20, true) as $key => $total) {
            $topMerchants[] = [
                'name' => $merchantLabels[$key],
                'count' => $merchantCounts[$key],
                'total' => $total->toDatabaseString(),
            ];
        }

        $recurringBillRows = DB::table('recurring_bills')
            ->where('user_id', $user->id)
            ->whereIn('status', ['suggested', 'active', 'unpaid'])
            ->orderBy('next_due_date')
            ->limit(6)
            ->get()
            ->map(static fn ($row): array => [
                'name' => (string) $row->merchant_name,
                'kind' => 'bill',
                'count' => 1,
                'last_date' => $row->next_due_date ? (string) $row->next_due_date : null,
                'amount' => (string) $row->average_amount,
                'currency' => (string) $row->currency,
                'source' => 'estimate',
            ])
            ->all();

        $recurringSeen = array_flip(array_map(static fn (array $r): string => mb_strtolower($r['name']).'|'.$r['kind'], $recurringBillRows));
        $hiddenNames = DB::table('recurring_bills')->where('user_id', $user->id)
            ->whereIn('status', ['hidden_suggested', 'hidden_active', 'hidden_unpaid', 'hidden_paid', 'hidden_overdue'])
            ->pluck('merchant_name')->map(static fn ($name): string => mb_strtolower(trim((string) $name)))->all();
        $hiddenNames = array_merge($hiddenNames, is_array($user->preferences['excluded_recurring_patterns'] ?? null) ? $user->preferences['excluded_recurring_patterns'] : []);
        foreach ($hiddenNames as $name) {
            $recurringSeen[$name.'|bill'] = true;
        }

        $recurringGroups = Transaction::query()
            ->with('merchant')
            ->forOwner($user)
            ->counted()
            ->whereIn('transaction_type', [TransactionType::Expense, TransactionType::Income])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(250)
            ->get()
            ->groupBy(fn (Transaction $t): string => mb_strtolower(trim((string) ($t->merchant?->name ?? $t->description))).'|'.$t->transaction_type->value)
            ->filter(fn ($group): bool => $group->count() >= 2)
            ->map(function ($group): array {
                /** @var Transaction $latest */
                $latest = $group->first();

                return [
                    'name' => (string) ($latest->merchant?->name ?? $latest->description),
                    'kind' => $latest->transaction_type === TransactionType::Income ? 'salary' : 'bill',
                    'count' => $group->count(),
                    'last_date' => $latest->transaction_date?->toDateString(),
                    'amount' => (string) $latest->amount,
                    'currency' => (string) $latest->currency_code,
                    'source' => 'history',
                ];
            })
            ->filter(static fn (array $item): bool => ! isset($recurringSeen[mb_strtolower($item['name']).'|'.$item['kind']]))
            ->sortByDesc(static fn (array $item): string => (string) ($item['last_date'] ?? ''))
            ->values()
            ->all();

        $recurringItems = array_slice([...$recurringBillRows, ...$recurringGroups], 0, 6);

        $periodTxns = Transaction::query()
            ->forOwner($user)
            ->counted()
            ->whereIn('transaction_type', [
                TransactionType::Income,
                TransactionType::Refund,
                TransactionType::Expense,
                TransactionType::Fee,
            ])
            ->whereBetween('transaction_date', [$fromDate, $toDate])
            ->get(['transaction_type', 'amount', 'currency_code', 'transaction_date']);

        $periodIncomeItems = [];
        $periodExpenseItems = [];
        foreach ($periodTxns as $txn) {
            $item = [
                'amount' => (string) $txn->amount,
                'currency_code' => (string) ($txn->currency_code ?: $baseCurrency),
                'date' => $txn->transaction_date?->toDateString() ?? $toDate,
            ];
            if (in_array($txn->transaction_type, [TransactionType::Income, TransactionType::Refund], true)) {
                $periodIncomeItems[] = $item;
            } else {
                $periodExpenseItems[] = $item;
            }
        }

        $periodIncomeAgg = $fx->aggregateToBase($periodIncomeItems, $baseCurrency);
        $periodExpenseAgg = $fx->aggregateToBase($periodExpenseItems, $baseCurrency);
        $periodFxMissing = $fx->mergeMissing([$periodIncomeAgg, $periodExpenseAgg]);
        $periodIncome = $periodIncomeAgg['converted_total'];
        $periodExpenses = $periodExpenseAgg['converted_total'];

        $sixMonthCashflow = [];
        for ($i = 5; $i >= 0; $i--) {
            $mStart = $today->copy()->startOfMonth()->subMonths($i);
            $mEnd = $mStart->copy()->endOfMonth();
            $mTxns = Transaction::query()
                ->forOwner($user)
                ->counted()
                ->whereIn('transaction_type', [
                    TransactionType::Income,
                    TransactionType::Refund,
                    TransactionType::Expense,
                    TransactionType::Fee,
                ])
                ->whereBetween('transaction_date', [$mStart->toDateString(), $mEnd->toDateString()])
                ->get(['transaction_type', 'amount', 'currency_code', 'transaction_date']);

            $mIncomeItems = [];
            $mExpenseItems = [];
            foreach ($mTxns as $txn) {
                $item = [
                    'amount' => (string) $txn->amount,
                    'currency_code' => (string) ($txn->currency_code ?: $baseCurrency),
                    'date' => $txn->transaction_date?->toDateString() ?? $mEnd->toDateString(),
                ];
                if (in_array($txn->transaction_type, [TransactionType::Income, TransactionType::Refund], true)) {
                    $mIncomeItems[] = $item;
                } else {
                    $mExpenseItems[] = $item;
                }
            }

            $sixMonthCashflow[] = [
                'label' => $mStart->locale('id')->translatedFormat('M'),
                'income' => $fx->aggregateToBase($mIncomeItems, $baseCurrency)['converted_total'],
                'expense' => $fx->aggregateToBase($mExpenseItems, $baseCurrency)['converted_total'],
                'is_current' => $i === 0,
            ];
        }

        $allAccounts = FinancialAccount::query()
            ->forOwner($user)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $accountTxns = Transaction::query()
            ->forOwner($user)
            ->counted()
            ->get(['transaction_type', 'amount', 'financial_account_id', 'destination_financial_account_id']);

        $liveBalances = [];
        foreach ($allAccounts as $account) {
            $liveBalances[$account->id] = (string) $account->opening_balance;
        }

        foreach ($accountTxns as $txn) {
            $amt = (string) $txn->amount;
            $srcId = $txn->financial_account_id;
            $dstId = $txn->destination_financial_account_id;

            if ($srcId !== null && isset($liveBalances[$srcId])) {
                if (in_array($txn->transaction_type, [TransactionType::Income, TransactionType::Refund], true)) {
                    $liveBalances[$srcId] = bcadd($liveBalances[$srcId], $amt, 2);
                } elseif (in_array($txn->transaction_type, [TransactionType::Expense, TransactionType::Fee, TransactionType::Transfer], true)) {
                    $liveBalances[$srcId] = bcsub($liveBalances[$srcId], $amt, 2);
                }
            }

            if ($txn->transaction_type === TransactionType::Transfer && $dstId !== null && isset($liveBalances[$dstId])) {
                $liveBalances[$dstId] = bcadd($liveBalances[$dstId], $amt, 2);
            }
        }

        $accountSummaries = $allAccounts
            ->map(static fn (FinancialAccount $a): array => [
                'id' => $a->id,
                'name' => $a->name,
                'account_type' => $a->account_type->value,
                'account_number_masked' => $a->account_number_masked,
                'currency_code' => $a->currency_code,
                'balance' => $liveBalances[$a->id] ?? '0.00',
            ])
            ->filter(static fn (array $a): bool => bccomp($a['balance'], '0.00', 2) !== 0)
            ->sortByDesc(static fn (array $a): float => abs((float) $a['balance']))
            ->values()
            ->all();

        return Inertia::render('Foundation/Status', [
            'appName' => (string) config('app.name', 'AI Accountant'),
            'milestone' => 'M14 V1 Release Candidate',
            'baseCurrency' => $baseCurrency,
            'fxSummary' => $periodFxMissing,
            'onboarding' => [
                'account_count' => $allAccounts->count(),
                'transaction_count' => Transaction::query()->forOwner($user)->count(),
            ],
            'storageTimezone' => (string) config('app.timezone', 'UTC'),
            'displayTimezone' => (string) ($user->timezone ?? config('accountant.display_timezone', 'Asia/Jakarta')),
            'queueDriver' => (string) config('queue.default', 'database'),
            'aiEnabled' => (bool) config('ai.enabled', false),
            'recentAuditLogs' => AuditLogResource::collection($recentAuditLogs)->resolve($request),
            'dashboard' => $reports->dashboard($user, $fromDate, $toDate),
            'expenses' => $reports->expenseAnalytics($user, $fromDate, $toDate),
            'netWorthHistory' => $netWorth->history($user, 12),
            'dailySpending' => $reports->dailySpending($user, $fromDate, $toDate),
            'recentTransactions' => $recentTransactions->map(fn (Transaction $t): array => [
                'id' => $t->id,
                'description' => $t->merchant?->name ?? $t->description,
                'transaction_type' => $t->transaction_type->value,
                'transaction_date' => $t->transaction_date?->toDateString(),
                'amount' => (string) ($t->base_amount ?? $t->amount),
                'currency_code' => $t->currency_code,
                'status' => $t->status->value,
                'account_name' => $t->financialAccount?->name,
                'category_name' => $t->category?->name,
            ])->values()->all(),
            'topMerchants' => $topMerchants,
            'recurringItems' => $recurringItems,
            'dueBillReminders' => $bills->remindersForOwner($user, 5),
            'manualBills' => array_values(array_filter($manualBills->forOwner($user), static fn (array $bill): bool => $bill['is_active'] && $bill['next_due'] !== null && $bill['next_due'] <= now('Asia/Jakarta')->addDays($bill['reminder_days'])->toDateString())),
            'billReminderPreferences' => $bills->reminderPreferences($user),
            'postedTransactionCount' => Transaction::query()->forOwner($user)->counted()->whereBetween('transaction_date', [$fromDate, $toDate])->count(),
            'unpostedTransactionCount' => Transaction::query()->forOwner($user)
                ->where('status', TransactionStatus::Confirmed)
                ->whereDate('transaction_date', '<=', $toDate)
                ->count(),
            'pendingReviewCount' => ReconciliationMatch::query()
                ->forOwner($user)
                ->where('status', ReconciliationMatchStatus::NeedsReview)
                ->count()
                + Transaction::query()
                    ->forOwner($user)
                    ->where('status', TransactionStatus::Candidate)
                    ->count(),
            'activePeriod' => $period,
            'periodFromDate' => $fromDate,
            'periodToDate' => $toDate,
            'monthlySummary' => [
                'income' => (string) $periodIncome,
                'expense' => (string) $periodExpenses,
                'net' => bcsub((string) $periodIncome, (string) $periodExpenses, 2),
            ],
            'sixMonthCashflow' => $sixMonthCashflow,
            'accountSummaries' => $accountSummaries,
        ]);
    }
}

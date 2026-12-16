<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domains\Identity\Models\AuditLog;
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
use Inertia\Inertia;
use Inertia\Response;

final class FoundationStatusController extends Controller
{
    public function __invoke(
        Request $request,
        FinancialReportService $reports,
        NetWorthService $netWorth,
    ): Response {
        /** @var User $user */
        $user = $request->user();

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
            ->where('transaction_type', TransactionType::Expense)
            ->counted()
            ->whereBetween('transaction_date', [$fromDate, $toDate])
            ->get();

        $merchantTotals = [];
        $merchantCounts = [];
        foreach ($postedExpenses as $txn) {
            $name = $txn->merchant?->name ?? $txn->description;
            if (! isset($merchantTotals[$name])) {
                $merchantTotals[$name] = MoneyDecimal::zero();
                $merchantCounts[$name] = 0;
            }
            $merchantTotals[$name] = $merchantTotals[$name]->plus(
                MoneyDecimal::of((string) ($txn->base_amount ?? $txn->amount ?? '0.00')),
            );
            $merchantCounts[$name]++;
        }

        uasort($merchantTotals, static fn (MoneyDecimal $a, MoneyDecimal $b): int => $b->compareTo($a));
        $topMerchants = [];
        foreach (array_slice($merchantTotals, 0, 20, true) as $name => $total) {
            $topMerchants[] = [
                'name' => $name,
                'count' => $merchantCounts[$name],
                'total' => $total->toDatabaseString(),
            ];
        }

        $recurringGroups = Transaction::query()
            ->with('merchant')
            ->forOwner($user)
            ->counted()
            ->whereIn('transaction_type', [TransactionType::Expense, TransactionType::Income])
            ->orderByDesc('transaction_date')
            ->limit(200)
            ->get()
            ->groupBy(fn (Transaction $t): string => strtolower(trim((string) ($t->merchant?->name ?? $t->description))).'|'.$t->transaction_type->value)
            ->filter(fn ($group): bool => $group->count() >= 2)
            ->map(function ($group): array {
                /** @var Transaction $latest */
                $latest = $group->first();

                return [
                    'name' => (string) ($latest->merchant?->name ?? $latest->description),
                    'kind' => $latest->transaction_type === TransactionType::Income ? 'salary' : 'bill',
                    'count' => $group->count(),
                    'last_date' => $latest->transaction_date?->toDateString(),
                    'amount' => (string) ($latest->base_amount ?? $latest->amount),
                ];
            })
            ->sortByDesc('count')
            ->take(6)
            ->values()
            ->all();

        $periodIncome = Transaction::query()
            ->forOwner($user)
            ->counted()
            ->whereIn('transaction_type', [TransactionType::Income, TransactionType::Refund])
            ->whereBetween('transaction_date', [$fromDate, $toDate])
            ->sum('amount');

        $periodExpenses = Transaction::query()
            ->forOwner($user)
            ->counted()
            ->whereIn('transaction_type', [TransactionType::Expense, TransactionType::Fee])
            ->whereBetween('transaction_date', [$fromDate, $toDate])
            ->sum('amount');

        $sixMonthCashflow = [];
        for ($i = 5; $i >= 0; $i--) {
            $mStart = $today->copy()->startOfMonth()->subMonths($i);
            $mEnd = $mStart->copy()->endOfMonth();
            $mIncome = (string) Transaction::query()
                ->forOwner($user)
                ->counted()
                ->whereIn('transaction_type', [TransactionType::Income, TransactionType::Refund])
                ->whereBetween('transaction_date', [$mStart->toDateString(), $mEnd->toDateString()])
                ->sum('amount');
            $mExpense = (string) Transaction::query()
                ->forOwner($user)
                ->counted()
                ->whereIn('transaction_type', [TransactionType::Expense, TransactionType::Fee])
                ->whereBetween('transaction_date', [$mStart->toDateString(), $mEnd->toDateString()])
                ->sum('amount');
            $sixMonthCashflow[] = [
                'label' => $mStart->locale('id')->translatedFormat('M'),
                'income' => $mIncome,
                'expense' => $mExpense,
                'is_current' => $i === 0,
            ];
        }

        $accountSummaries = FinancialAccount::query()
            ->forOwner($user)
            ->where('is_active', true)
            ->orderBy('id')
            ->limit(6)
            ->get()
            ->map(fn (FinancialAccount $a): array => [
                'id' => $a->id,
                'name' => $a->name,
                'account_type' => $a->account_type->value,
                'account_number_masked' => $a->account_number_masked,
                'currency_code' => $a->currency_code,
                'balance' => (string) $a->opening_balance,
            ])
            ->values()
            ->all();

        return Inertia::render('Foundation/Status', [
            'appName' => (string) config('app.name', 'AI Accountant'),
            'milestone' => 'M14 V1 Release Candidate',
            'baseCurrency' => (string) config('accountant.base_currency', 'IDR'),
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
            'recurringItems' => $recurringGroups,
            'postedTransactionCount' => Transaction::query()->forOwner($user)->counted()->whereBetween('transaction_date', [$fromDate, $toDate])->count(),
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

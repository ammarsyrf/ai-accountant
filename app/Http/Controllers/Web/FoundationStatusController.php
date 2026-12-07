<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domains\Identity\Models\AuditLog;
use App\Domains\Reconciliation\Enums\ReconciliationMatchStatus;
use App\Domains\Reconciliation\Models\ReconciliationMatch;
use App\Domains\Reports\Services\FinancialReportService;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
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

        $period = (string) $request->query('period', '30d');
        $today = now()->utc();
        $toDate = $today->toDateString();
        $fromDate = match ($period) {
            '3m' => $today->subMonths(3)->toDateString(),
            '6m' => $today->subMonths(6)->toDateString(),
            'ytd' => $today->startOfYear()->toDateString(),
            '1y' => $today->subYear()->toDateString(),
            'all' => '2000-01-01',
            default => $today->subDays(30)->toDateString(),
        };

        $recentAuditLogs = AuditLog::query()
            ->forOwner($user)
            ->latest('id')
            ->limit(5)
            ->get();

        $recentTransactions = Transaction::query()
            ->with(['category', 'merchant', 'financialAccount'])
            ->forOwner($user)
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $postedExpenses = Transaction::query()
            ->with('merchant')
            ->forOwner($user)
            ->where('transaction_type', TransactionType::Expense)
            ->where('status', TransactionStatus::Posted)
            ->whereBetween('transaction_date', [$fromDate, $toDate])
            ->get();

        $merchantTotals = [];
        foreach ($postedExpenses as $txn) {
            $name = $txn->merchant?->name ?? $txn->description;
            if (! isset($merchantTotals[$name])) {
                $merchantTotals[$name] = MoneyDecimal::zero();
            }
            $merchantTotals[$name] = $merchantTotals[$name]->plus(
                MoneyDecimal::of((string) ($txn->base_amount ?? $txn->amount ?? '0.00')),
            );
        }

        uasort($merchantTotals, static fn (MoneyDecimal $a, MoneyDecimal $b): int => $b->compareTo($a));
        $topMerchants = [];
        foreach (array_slice($merchantTotals, 0, 5, true) as $name => $total) {
            $topMerchants[] = [
                'name' => $name,
                'total' => $total->toDatabaseString(),
            ];
        }

        return Inertia::render('Foundation/Status', [
            'appName' => (string) config('app.name', 'AI Accountant'),
            'milestone' => 'M14 V1 Release Candidate',
            'baseCurrency' => (string) config('accountant.base_currency', 'IDR'),
            'storageTimezone' => (string) config('app.timezone', 'UTC'),
            'displayTimezone' => (string) ($user->timezone ?? config('accountant.display_timezone', 'Asia/Jakarta')),
            'queueDriver' => (string) config('queue.default', 'database'),
            'aiEnabled' => (bool) config('accountant.ai_enabled', false),
            'recentAuditLogs' => AuditLogResource::collection($recentAuditLogs)->resolve($request),
            'dashboard' => $reports->dashboard($user, $fromDate, $toDate),
            'expenses' => $reports->expenseAnalytics($user, $fromDate, $toDate),
            'netWorthHistory' => $netWorth->history($user, 12),
            'recentTransactions' => $recentTransactions->map(fn (Transaction $t): array => [
                'id' => $t->id,
                'description' => $t->description,
                'transaction_type' => $t->transaction_type->value,
                'transaction_date' => $t->transaction_date?->toDateString(),
                'amount' => (string) ($t->base_amount ?? $t->amount),
                'currency_code' => $t->currency_code,
                'status' => $t->status->value,
                'account_name' => $t->financialAccount?->name,
                'category_name' => $t->category?->name,
            ])->values()->all(),
            'topMerchants' => $topMerchants,
            'postedTransactionCount' => Transaction::query()->forOwner($user)->where('status', TransactionStatus::Posted)->count(),
            'pendingReviewCount' => ReconciliationMatch::query()
                ->forOwner($user)
                ->where('status', ReconciliationMatchStatus::NeedsReview)
                ->count()
                + Transaction::query()
                    ->forOwner($user)
                    ->where('status', TransactionStatus::Candidate)
                    ->count(),
            'activePeriod' => $period,
        ]);
    }
}

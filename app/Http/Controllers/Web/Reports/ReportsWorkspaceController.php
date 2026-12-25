<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Reports;

use App\Domains\Accounting\Services\FxRateService;
use App\Domains\Reports\Services\FinancialReportService;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ReportsWorkspaceController extends Controller
{
    public function index(Request $request, FinancialReportService $reports, FxRateService $fx): Response
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $fromDate = (string) ($validated['from_date'] ?? now()->utc()->startOfMonth()->toDateString());
        $toDate = (string) ($validated['to_date'] ?? now()->utc()->toDateString());
        $baseCurrency = $fx->resolveBaseCurrency($user);

        $transactions = Transaction::query()->forOwner($user)->counted()
            ->whereBetween('transaction_date', [$fromDate, $toDate])->get();
        $incomeItems = [];
        $expenseItems = [];
        foreach ($transactions as $transaction) {
            $item = [
                'amount' => (string) $transaction->amount,
                'currency_code' => (string) ($transaction->currency_code ?: $baseCurrency),
                'date' => $transaction->transaction_date?->toDateString() ?? $toDate,
            ];
            if ($transaction->transaction_type === TransactionType::Income) {
                $incomeItems[] = $item;
            } elseif ($transaction->transaction_type === TransactionType::Expense) {
                $expenseItems[] = $item;
            }
        }

        $incomeAgg = $fx->aggregateToBase($incomeItems, $baseCurrency);
        $expenseAgg = $fx->aggregateToBase($expenseItems, $baseCurrency);
        $missingFx = $fx->mergeMissing([$incomeAgg, $expenseAgg]);
        $income = MoneyDecimal::of($incomeAgg['converted_total']);
        $expenses = MoneyDecimal::of($expenseAgg['converted_total']);

        return Inertia::render('Reports/Index', [
            'report' => $reports->dashboard($user, $fromDate, $toDate),
            'expenses' => $reports->expenseAnalytics($user, $fromDate, $toDate),
            'transactionSummary' => [
                'base_currency' => $baseCurrency,
                'income' => $income->toDatabaseString(),
                'expenses' => $expenses->toDatabaseString(),
                'net' => $income->minus($expenses)->toDatabaseString(),
                'count' => $transactions->count(),
                'unposted_count' => $transactions->where('status', TransactionStatus::Confirmed)->count(),
                'is_complete' => $missingFx['is_complete'],
                'missing_count' => $missingFx['missing_count'],
                'unconverted_by_currency' => $missingFx['unconverted_by_currency'],
            ],
        ]);
    }
}

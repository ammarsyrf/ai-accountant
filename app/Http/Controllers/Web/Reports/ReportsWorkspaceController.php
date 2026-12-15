<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Reports;

use App\Domains\Reports\Services\FinancialReportService;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Support\Money\MoneyDecimal;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ReportsWorkspaceController extends Controller
{
    public function index(Request $request, FinancialReportService $reports): Response
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $fromDate = (string) ($validated['from_date'] ?? now()->utc()->startOfMonth()->toDateString());
        $toDate = (string) ($validated['to_date'] ?? now()->utc()->toDateString());

        $transactions = Transaction::query()->forOwner($user)->counted()
            ->whereBetween('transaction_date', [$fromDate, $toDate])->get();
        $income = MoneyDecimal::zero();
        $expenses = MoneyDecimal::zero();
        foreach ($transactions as $transaction) {
            $amount = MoneyDecimal::of((string) ($transaction->base_amount ?? $transaction->amount));
            if ($transaction->transaction_type === TransactionType::Income) {
                $income = $income->plus($amount);
            } elseif ($transaction->transaction_type === TransactionType::Expense) {
                $expenses = $expenses->plus($amount);
            }
        }

        return Inertia::render('Reports/Index', [
            'report' => $reports->dashboard($user, $fromDate, $toDate),
            'expenses' => $reports->expenseAnalytics($user, $fromDate, $toDate),
            'transactionSummary' => [
                'income' => $income->toDatabaseString(),
                'expenses' => $expenses->toDatabaseString(),
                'net' => $income->minus($expenses)->toDatabaseString(),
                'count' => $transactions->count(),
                'unposted_count' => $transactions->where('status', TransactionStatus::Confirmed)->count(),
            ],
        ]);
    }
}

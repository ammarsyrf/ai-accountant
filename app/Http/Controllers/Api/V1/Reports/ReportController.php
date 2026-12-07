<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Domains\Reports\Services\FinancialReportService;
use App\Domains\Wealth\Services\NetWorthService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ReportController extends Controller
{
    public function dashboard(Request $request, FinancialReportService $reports): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$fromDate, $toDate] = $this->resolveDateRange($request);

        return ApiResponse::success($reports->dashboard($user, $fromDate, $toDate));
    }

    public function incomeStatement(Request $request, FinancialReportService $reports): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$fromDate, $toDate] = $this->resolveDateRange($request);

        return ApiResponse::success($reports->incomeStatement($user, $fromDate, $toDate));
    }

    public function balanceSheet(Request $request, FinancialReportService $reports): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'as_of_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $asOfDate = (string) ($validated['as_of_date'] ?? now()->utc()->toDateString());

        return ApiResponse::success($reports->balanceSheet($user, $asOfDate));
    }

    public function cashFlow(Request $request, FinancialReportService $reports): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$fromDate, $toDate] = $this->resolveDateRange($request);

        return ApiResponse::success($reports->cashFlow($user, $fromDate, $toDate));
    }

    public function netWorth(Request $request, NetWorthService $netWorth): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($netWorth->calculateAsOf($user));
    }

    public function expenses(Request $request, FinancialReportService $reports): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$fromDate, $toDate] = $this->resolveDateRange($request);

        return ApiResponse::success($reports->expenseAnalytics($user, $fromDate, $toDate));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveDateRange(Request $request): array
    {
        $validated = $request->validate([
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $fromDate = (string) ($validated['from_date'] ?? now()->utc()->startOfMonth()->toDateString());
        $toDate = (string) ($validated['to_date'] ?? now()->utc()->toDateString());

        return [$fromDate, $toDate];
    }
}

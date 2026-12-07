<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Reports;

use App\Domains\Reports\Services\FinancialReportService;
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

        return Inertia::render('Reports/Index', [
            'report' => $reports->dashboard($user, $fromDate, $toDate),
            'expenses' => $reports->expenseAnalytics($user, $fromDate, $toDate),
        ]);
    }
}

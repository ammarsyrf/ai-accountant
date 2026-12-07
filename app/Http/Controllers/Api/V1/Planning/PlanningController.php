<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Planning;

use App\Domains\Planning\Models\Budget;
use App\Domains\Planning\Models\FinancialGoal;
use App\Domains\Planning\Services\PlanningService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class PlanningController extends Controller
{
    public function budgets(Request $request, PlanningService $planning): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', Budget::class);

        return ApiResponse::success([
            'items' => $planning->listBudgetsWithProgress($user),
        ]);
    }

    public function storeBudget(Request $request, PlanningService $planning): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('create', Budget::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'category_id' => ['nullable', 'integer'],
            'period_type' => ['nullable', 'string', Rule::in(['monthly', 'quarterly', 'yearly'])],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'amount_limit' => ['required', 'string', 'max:32'],
            'alert_threshold_percent' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $budget = $planning->createBudget($user, $validated, $request);

        return ApiResponse::success([
            'item' => $planning->formatBudget($user, $budget),
        ], status: 201);
    }

    public function updateBudget(Request $request, Budget $budget, PlanningService $planning): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $budget);

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:160'],
            'amount_limit' => ['nullable', 'string', 'max:32'],
            'alert_threshold_percent' => ['nullable', 'integer', 'min:1', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $updated = $planning->updateBudget($user, $budget, $validated, $request);

        return ApiResponse::success([
            'item' => $planning->formatBudget($user, $updated),
        ]);
    }

    public function goals(Request $request, PlanningService $planning): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', FinancialGoal::class);

        return ApiResponse::success([
            'items' => $planning->listGoalsWithProgress($user),
        ]);
    }

    public function storeGoal(Request $request, PlanningService $planning): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('create', FinancialGoal::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'target_amount' => ['required', 'string', 'max:32'],
            'current_amount' => ['nullable', 'string', 'max:32'],
            'target_date' => ['nullable', 'date_format:Y-m-d'],
            'linked_financial_account_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $goal = $planning->createGoal($user, $validated, $request);

        return ApiResponse::success([
            'item' => $planning->formatGoal($goal),
        ], status: 201);
    }

    public function updateGoal(Request $request, FinancialGoal $financialGoal, PlanningService $planning): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $financialGoal);

        $validated = $request->validate([
            'target_amount' => ['nullable', 'string', 'max:32'],
            'current_amount' => ['nullable', 'string', 'max:32'],
            'status' => ['nullable', 'string', Rule::in(['active', 'completed', 'paused'])],
        ]);

        $updated = $planning->updateGoal($user, $financialGoal, $validated, $request);

        return ApiResponse::success([
            'item' => $planning->formatGoal($updated),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Planning;

use App\Domains\Planning\Models\Budget;
use App\Domains\Planning\Models\FinancialGoal;
use App\Domains\Planning\Services\PlanningService;
use App\Domains\Transactions\Models\Category;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class PlanningWorkspaceController extends Controller
{
    public function index(Request $request, PlanningService $planning): Response
    {
        /** @var User $user */
        $user = $request->user();

        $categories = Category::query()
            ->forOwner($user)
            ->where('category_type', 'expense')
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('Planning/Index', [
            'budgets' => $planning->listBudgetsWithProgress($user),
            'goals' => $planning->listGoalsWithProgress($user),
            'categories' => $categories->map(fn (Category $c): array => [
                'id' => $c->id,
                'name' => $c->name,
            ])->values()->all(),
        ]);
    }

    public function storeBudget(Request $request, PlanningService $planning): RedirectResponse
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
        ]);

        $planning->createBudget($user, $validated, $request);

        return back()->with('status', 'Budget created.');
    }

    public function storeGoal(Request $request, PlanningService $planning): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('create', FinancialGoal::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'target_amount' => ['required', 'string', 'max:32'],
            'current_amount' => ['nullable', 'string', 'max:32'],
            'target_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $planning->createGoal($user, $validated, $request);

        return back()->with('status', 'Financial goal created.');
    }
}

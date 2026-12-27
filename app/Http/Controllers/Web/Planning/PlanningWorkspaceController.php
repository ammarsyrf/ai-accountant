<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Planning;

use App\Domains\Planning\Models\Budget;
use App\Domains\Planning\Models\FinancialGoal;
use App\Domains\Planning\Services\BillReminderDeliveryService;
use App\Domains\Planning\Services\PlanningService;
use App\Domains\Planning\Services\RecurringBillService;
use App\Domains\Transactions\Models\Category;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class PlanningWorkspaceController extends Controller
{
    public function index(Request $request, PlanningService $planning, RecurringBillService $bills, BillReminderDeliveryService $delivery): Response
    {
        /** @var User $user */
        $user = $request->user();

        $categories = Category::query()
            ->forOwner($user)
            ->where('category_type', 'expense')
            ->orderBy('name')
            ->get(['id', 'name']);

        $recurringBills = DB::table('recurring_bills')
            ->where('user_id', $user->id)
            ->orderBy('next_due_date')
            ->get(['id', 'merchant_name', 'category_id', 'average_amount', 'currency', 'interval_days', 'next_due_date', 'status'])
            ->map(static fn (object $b): array => [
                'id' => (int) $b->id,
                'merchant_name' => (string) $b->merchant_name,
                'category_id' => $b->category_id !== null ? (int) $b->category_id : null,
                'average_amount' => (string) $b->average_amount,
                'currency' => (string) $b->currency,
                'interval_days' => (int) $b->interval_days,
                'next_due_date' => $b->next_due_date !== null ? (string) $b->next_due_date : null,
                'status' => (string) $b->status,
            ])
            ->values()
            ->all();

        $userRules = DB::table('user_rules')
            ->where('user_id', $user->id)
            ->orderBy('priority')
            ->orderBy('id')
            ->get(['id', 'match_type', 'pattern', 'category_id', 'priority', 'is_active'])
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id,
                'match_type' => (string) $r->match_type,
                'pattern' => (string) $r->pattern,
                'category_id' => (int) $r->category_id,
                'priority' => (int) $r->priority,
                'is_active' => (bool) $r->is_active,
            ])
            ->values()
            ->all();

        return Inertia::render('Planning/Index', [
            'budgets' => $planning->listBudgetsWithProgress($user),
            'goals' => $planning->listGoalsWithProgress($user),
            'categories' => $categories->map(fn (Category $c): array => [
                'id' => $c->id,
                'name' => $c->name,
            ])->values()->all(),
            'recurringBills' => $recurringBills,
            'userRules' => $userRules,
            'billReminderPreferences' => $bills->reminderPreferences($user),
            'billReminderChannels' => $delivery->channelStatus(),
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

    public function detectBills(Request $request, RecurringBillService $bills): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $count = $bills->detectAndSync($user);

        return back()->with('status', "Terdeteksi {$count} tagihan rutin.");
    }

    public function updateBillStatus(Request $request, int $billId): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $bill = DB::table('recurring_bills')->where('id', $billId)->first();
        abort_if($bill === null, 404);
        abort_unless((int) $bill->user_id === $user->id, 403);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['suggested', 'active', 'unpaid', 'paid', 'overdue'])],
        ]);

        DB::table('recurring_bills')->where('id', $billId)->update([
            'status' => $validated['status'],
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Status tagihan diperbarui.');
    }

    public function updateReminderPreferences(Request $request, RecurringBillService $bills, BillReminderDeliveryService $delivery): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'days' => ['required', 'integer', 'min:1', 'max:30'],
            'channels' => ['nullable', 'array'],
            'channels.in_app' => ['sometimes', 'boolean'],
            'channels.email' => ['sometimes', 'boolean'],
            'channels.push' => ['sometimes', 'boolean'],
        ]);

        $channels = null;
        if (isset($validated['channels']) && is_array($validated['channels'])) {
            $status = $delivery->channelStatus();
            $channels = [
                'in_app' => (bool) ($validated['channels']['in_app'] ?? true),
                'email' => $status['email']['configured'] && (bool) ($validated['channels']['email'] ?? false),
                'push' => $status['push']['configured'] && (bool) ($validated['channels']['push'] ?? false),
            ];
        }

        $bills->updateReminderPreferences($user, (bool) $validated['enabled'], (int) $validated['days'], $channels);

        return back()->with('status', 'Preferensi pengingat tagihan diperbarui.');
    }

    public function dismissReminder(Request $request, int $billId, RecurringBillService $bills): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'due_date' => ['required', 'date_format:Y-m-d'],
        ]);

        $bills->dismissReminder($user, $billId, $validated['due_date']);

        return back()->with('status', 'Pengingat siklus ini ditutup.');
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Planning;

use App\Domains\Planning\Models\Budget;
use App\Domains\Planning\Models\FinancialGoal;
use App\Domains\Planning\Services\BillReminderDeliveryService;
use App\Domains\Planning\Services\ManualBillService;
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
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class PlanningWorkspaceController extends Controller
{
    public function index(Request $request, PlanningService $planning, RecurringBillService $bills, BillReminderDeliveryService $delivery, ManualBillService $manualBills): Response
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
            ->whereNotIn('status', ['hidden_suggested', 'hidden_active', 'hidden_unpaid', 'hidden_paid', 'hidden_overdue'])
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
            'hiddenRecurringBills' => DB::table('recurring_bills')->where('user_id', $user->id)
                ->whereIn('status', ['hidden_suggested', 'hidden_active', 'hidden_unpaid', 'hidden_paid', 'hidden_overdue'])
                ->orderBy('merchant_name')->get(['id', 'merchant_name'])->all(),
            'manualBills' => $manualBills->forOwner($user),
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

    public function storeManualBill(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'request_key' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:160'],
            'amount' => ['required', 'regex:/^\d{1,18}(\.\d{1,2})?$/', 'numeric', 'gt:0'],
            'first_due_date' => ['required', 'date_format:Y-m-d'],
            'installments' => ['required', 'integer', 'min:1', 'max:120'],
            'bill_type' => ['sometimes', Rule::in(['installment', 'monthly', 'prepaid'])],
            'reminder_days' => ['sometimes', 'integer', Rule::in([3, 7, 14, 30])],
        ]);

        DB::table('manual_bills')->insertOrIgnore([
            'user_id' => $request->user()->id,
            'request_key' => $validated['request_key'],
            'name' => trim($validated['name']),
            'amount' => $validated['amount'],
            'first_due_date' => $validated['first_due_date'],
            'installments' => $validated['installments'],
            'bill_type' => $validated['bill_type'] ?? 'installment',
            'reminder_days' => $validated['reminder_days'] ?? 14,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Tagihan manual disimpan.');
    }

    public function payManualBill(Request $request, int $billId, ManualBillService $bills): RedirectResponse
    {
        $validated = $request->validate(['cycle' => ['required', 'integer', 'min:1', 'max:65535']]);
        $bills->markPaid($request->user(), $billId, (int) $validated['cycle']);

        return back()->with('status', 'Periode ditandai selesai. Ini tidak membuat transaksi.');
    }

    public function undoManualBillPayment(Request $request, int $billId, ManualBillService $bills): RedirectResponse
    {
        $validated = $request->validate(['cycle' => ['required', 'integer', 'min:1', 'max:65535']]);
        $bills->undoPaid($request->user(), $billId, (int) $validated['cycle']);

        return back()->with('status', 'Tanda lunas dibatalkan.');
    }

    public function updateManualBill(Request $request, int $billId): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'amount' => ['required', 'regex:/^\d{1,18}(\.\d{1,2})?$/', 'numeric', 'gt:0'],
            'first_due_date' => ['required', 'date_format:Y-m-d'],
            'installments' => ['required', 'integer', 'min:1', 'max:120'],
            'bill_type' => ['sometimes', Rule::in(['installment', 'monthly', 'prepaid'])],
            'reminder_days' => ['sometimes', 'integer', Rule::in([3, 7, 14, 30])],
        ]);
        DB::transaction(static function () use ($request, $billId, $validated): void {
            $bill = DB::table('manual_bills')->where('user_id', $request->user()->id)->where('id', $billId)->lockForUpdate()->first();
            abort_if($bill === null, 404);
            $hasPayments = DB::table('manual_bill_payments')->where('manual_bill_id', $billId)->exists();
            if ($hasPayments && ($bill->bill_type === 'installment' || ($validated['first_due_date'] !== $bill->first_due_date) || (($validated['bill_type'] ?? 'installment') !== $bill->bill_type))) {
                throw ValidationException::withMessages(['manual_bill' => 'Batalkan tanda lunas sebelum mengubah jadwal.']);
            }
            DB::table('manual_bills')->where('id', $billId)->update([...$validated, 'name' => trim($validated['name']), 'updated_at' => now()]);
        });

        return back()->with('status', 'Tagihan manual diperbarui.');
    }

    public function setManualBillReminder(Request $request, int $billId): RedirectResponse
    {
        $validated = $request->validate(['reminder_days' => ['required', 'integer', Rule::in([3, 7, 14, 30])]]);
        $bill = DB::table('manual_bills')->where('user_id', $request->user()->id)->where('id', $billId);
        abort_unless((clone $bill)->exists(), 404);
        $bill->update(['reminder_days' => $validated['reminder_days'], 'updated_at' => now()]);

        return back()->with('status', 'Pengingat tagihan diperbarui.');
    }

    public function setManualBillActive(Request $request, int $billId): RedirectResponse
    {
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        $affected = DB::table('manual_bills')->where('user_id', $request->user()->id)->where('id', $billId)
            ->update(['is_active' => (bool) $validated['is_active'], 'updated_at' => now()]);
        abort_if($affected === 0 && ! DB::table('manual_bills')->where('user_id', $request->user()->id)->where('id', $billId)->exists(), 404);

        return back()->with('status', 'Status jadwal diperbarui.');
    }

    public function setManualBillAmount(Request $request, int $billId): RedirectResponse
    {
        $validated = $request->validate([
            'cycle' => ['required', 'integer', 'min:1', 'max:65535'],
            'amount' => ['required', 'regex:/^\d{1,18}(\.\d{1,2})?$/', 'numeric', 'gt:0'],
        ]);
        DB::transaction(static function () use ($request, $billId, $validated): void {
            $bill = DB::table('manual_bills')->where('user_id', $request->user()->id)->where('id', $billId)->lockForUpdate()->first();
            abort_if($bill === null, 404);
            abort_if($bill->bill_type === 'installment', 422);
            $paid = DB::table('manual_bill_payments')->where('manual_bill_id', $billId)->pluck('cycle')->map(static fn ($value): int => (int) $value)->all();
            $next = 1;
            while (in_array($next, $paid, true)) {
                $next++;
            }
            abort_if((int) $validated['cycle'] !== $next || ! $bill->is_active, 422);
            DB::table('manual_bill_amounts')->updateOrInsert(
                ['manual_bill_id' => $billId, 'cycle' => (int) $validated['cycle']],
                ['amount' => $validated['amount'], 'updated_at' => now(), 'created_at' => now()],
            );
        });

        return back()->with('status', 'Nominal periode disimpan.');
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

    public function setBillHidden(Request $request, int $billId): RedirectResponse
    {
        $validated = $request->validate(['hidden' => ['required', 'boolean']]);
        DB::transaction(static function () use ($request, $billId, $validated): void {
            $bill = DB::table('recurring_bills')->where('user_id', $request->user()->id)->where('id', $billId)->lockForUpdate()->first();
            abort_if($bill === null, 404);
            $status = (string) $bill->status;
            $original = str_starts_with($status, 'hidden_') ? substr($status, 7) : $status;
            abort_unless(in_array($original, ['suggested', 'active', 'unpaid', 'paid', 'overdue'], true), 422);
            DB::table('recurring_bills')->where('id', $billId)->update([
                'status' => $validated['hidden'] ? 'hidden_'.$original : $original,
                'updated_at' => now(),
            ]);
        });

        return back()->with('status', $validated['hidden'] ? 'Pola disembunyikan.' : 'Pola dikembalikan.');
    }

    public function deleteHiddenBill(Request $request, int $billId, RecurringBillService $bills): RedirectResponse
    {
        $bills->deleteHiddenPattern($request->user(), $billId);

        return back()->with('status', 'Pola dihapus.');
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

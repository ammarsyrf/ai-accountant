<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Accounting;

use App\Domains\Accounting\Enums\AccountType;
use App\Domains\Accounting\Models\AccountingPeriod;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Accounting\Services\AccountingPeriodService;
use App\Domains\Accounting\Services\LedgerPostingService;
use App\Domains\Accounting\Services\ReversalService;
use App\Domains\Identity\Services\AuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\ReopenPeriodRequest;
use App\Http\Requests\Accounting\ReverseJournalEntryRequest;
use App\Http\Requests\Accounting\StoreChartOfAccountRequest;
use App\Http\Requests\Accounting\StoreJournalEntryRequest;
use App\Http\Resources\Accounting\AccountingPeriodResource;
use App\Http\Resources\Accounting\ChartOfAccountResource;
use App\Http\Resources\Accounting\JournalEntryResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class AccountingOverviewController extends Controller
{
    public function index(Request $request, AccountingBootstrapper $bootstrapper): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (! ChartOfAccount::query()->forOwner($user)->exists()) {
            $bootstrapper->bootstrapOwner($user);
        }

        $accounts = ChartOfAccount::query()
            ->forOwner($user)
            ->orderBy('code')
            ->get();

        $periods = AccountingPeriod::query()
            ->forOwner($user)
            ->orderByDesc('start_date')
            ->get();

        $journals = JournalEntry::query()
            ->forOwner($user)
            ->with(['lines.account', 'period'])
            ->latest('entry_date')
            ->latest('id')
            ->limit(25)
            ->get();

        $fxRates = DB::table('fx_rates')
            ->orderByDesc('rate_date')
            ->orderBy('base_currency')
            ->limit(50)
            ->get(['id', 'base_currency', 'quote_currency', 'rate', 'rate_date', 'source'])
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id,
                'base_currency' => (string) $r->base_currency,
                'quote_currency' => (string) $r->quote_currency,
                'rate' => (string) $r->rate,
                'rate_date' => (string) $r->rate_date,
                'source' => (string) $r->source,
            ])
            ->values()
            ->all();

        return Inertia::render('Accounting/Index', [
            'accounts' => ChartOfAccountResource::collection($accounts)->resolve($request),
            'periods' => AccountingPeriodResource::collection($periods)->resolve($request),
            'journals' => JournalEntryResource::collection($journals)->resolve($request),
            'fxRates' => $fxRates,
            'accountTypes' => array_map(
                static fn (AccountType $type): string => $type->value,
                AccountType::cases(),
            ),
            'todayUtc' => now()->utc()->toDateString(),
        ]);
    }

    public function storeAccount(StoreChartOfAccountRequest $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $accountType = AccountType::from($validated['account_type']);

        $account = ChartOfAccount::query()->create([
            'user_id' => $user->id,
            'parent_id' => $validated['parent_id'] ?? null,
            'code' => trim((string) $validated['code']),
            'name' => trim((string) $validated['name']),
            'account_type' => $accountType,
            'normal_balance' => $accountType->defaultNormalBalance(),
            'currency_code' => (string) config('accountant.base_currency', 'IDR'),
            'is_system' => false,
            'is_active' => true,
        ]);

        $audit->record(
            action: 'account.created',
            actor: $user,
            auditable: $account,
            newValues: [
                'code' => $account->code,
                'name' => $account->name,
                'account_type' => $account->account_type->value,
            ],
            request: $request,
        );

        return back()->with('status', "Account {$account->code} created.");
    }

    public function storeJournal(StoreJournalEntryRequest $request, LedgerPostingService $postingService): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $entry = $postingService->post($user, $request->toPostJournalData());

        return back()->with('status', "Journal {$entry->entry_number} posted.");
    }

    public function reverseJournal(
        ReverseJournalEntryRequest $request,
        JournalEntry $journalEntry,
        ReversalService $reversalService,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $reversal = $reversalService->reverse(
            owner: $user,
            original: $journalEntry,
            reason: $request->string('reason')->toString(),
        );

        return back()->with('status', "Reversal {$reversal->entry_number} posted.");
    }

    public function closePeriod(
        Request $request,
        AccountingPeriod $accountingPeriod,
        AccountingPeriodService $service,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $accountingPeriod);

        $closed = $service->close($accountingPeriod, $user);

        return back()->with('status', "Period {$closed->name} closed.");
    }

    public function reopenPeriod(
        ReopenPeriodRequest $request,
        AccountingPeriod $accountingPeriod,
        AccountingPeriodService $service,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $reopened = $service->reopen($accountingPeriod, $user, $request->string('reason')->toString());

        return back()->with('status', "Period {$reopened->name} reopened.");
    }
}

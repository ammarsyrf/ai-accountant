<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Reconciliation;

use App\Domains\Reconciliation\Enums\ReconciliationMatchStatus;
use App\Domains\Reconciliation\Models\ReconciliationMatch;
use App\Domains\Reconciliation\Services\AnomalyDetectionService;
use App\Domains\Reconciliation\Services\InternalTransferMatcher;
use App\Domains\Reconciliation\Services\ReconciliationService;
use App\Domains\Transactions\Models\Category;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Models\Transaction;
use App\Http\Controllers\Controller;
use App\Http\Resources\Reconciliation\ReconciliationMatchResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class ReconciliationWorkspaceController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $relations = [
            'extractionItem.extractionResult.sourceMessage',
            'extractionItem.extractionResult.document',
            'matchedTransaction.financialAccount',
            'matchedTransaction.category',
            'matchedTransaction.merchant',
            'sourceTransaction.financialAccount',
            'sourceTransaction.category',
            'sourceTransaction.merchant',
        ];

        $reviewQueue = ReconciliationMatch::query()
            ->select('reconciliation_matches.*')
            ->leftJoin('extraction_items', 'extraction_items.id', '=', 'reconciliation_matches.extraction_item_id')
            ->leftJoin('transactions', 'transactions.id', '=', 'reconciliation_matches.matched_transaction_id')
            ->with($relations)
            ->where('reconciliation_matches.user_id', $user->id)
            ->where('reconciliation_matches.status', ReconciliationMatchStatus::NeedsReview)
            ->orderByRaw('COALESCE(extraction_items.transaction_date, transactions.transaction_date) DESC')
            ->orderByDesc('reconciliation_matches.id')
            ->get();

        $resolvedPaginator = ReconciliationMatch::query()
            ->select('reconciliation_matches.*')
            ->leftJoin('extraction_items', 'extraction_items.id', '=', 'reconciliation_matches.extraction_item_id')
            ->leftJoin('transactions', 'transactions.id', '=', 'reconciliation_matches.matched_transaction_id')
            ->with($relations)
            ->where('reconciliation_matches.user_id', $user->id)
            ->where('reconciliation_matches.status', '!=', ReconciliationMatchStatus::NeedsReview)
            ->orderByRaw('COALESCE(extraction_items.transaction_date, transactions.transaction_date) DESC')
            ->orderByDesc('reconciliation_matches.id')
            ->paginate(50)
            ->withQueryString();

        $matches = $reviewQueue->concat($resolvedPaginator->items())->values();

        $accounts = FinancialAccount::query()
            ->forOwner($user)
            ->orderBy('name')
            ->get(['id', 'name', 'account_type'])
            ->map(static fn (FinancialAccount $a): array => [
                'id' => $a->id,
                'name' => $a->name,
                'account_type' => $a->account_type->value,
            ])
            ->values();

        $categories = Category::query()
            ->forOwner($user)
            ->orderBy('name')
            ->get(['id', 'name', 'category_type'])
            ->map(static fn (Category $c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'category_type' => $c->category_type->value,
            ])
            ->values();

        return Inertia::render('Reconciliation/Index', [
            'matches' => ReconciliationMatchResource::collection($matches)->resolve($request),
            'accounts' => $accounts,
            'categories' => $categories,
            'anomalies' => app(AnomalyDetectionService::class)->detectForOwner($user),
            'transferCandidates' => app(InternalTransferMatcher::class)->findCandidates($user),
            'pagination' => [
                'current_page' => $resolvedPaginator->currentPage(),
                'last_page' => $resolvedPaginator->lastPage(),
                'per_page' => $resolvedPaginator->perPage(),
                'total' => $resolvedPaginator->total(),
                'from' => $resolvedPaginator->firstItem(),
                'to' => $resolvedPaginator->lastItem(),
            ],
        ]);
    }

    public function dismissAnomalies(Request $request, AnomalyDetectionService $detector): RedirectResponse
    {
        $validated = $request->validate([
            'keys' => ['required', 'array', 'min:1', 'max:1000'],
            'keys.*' => ['required', 'string', 'distinct', 'max:100'],
        ]);
        $user = $request->user();
        $available = array_column($detector->detectForOwner($user), 'key');
        $selected = array_values(array_intersect($validated['keys'], $available));
        $user->updatePreferencesAtomically(static function (array $prefs) use ($selected): array {
            $dismissed = is_array($prefs['dismissed_anomalies'] ?? null) ? $prefs['dismissed_anomalies'] : [];
            $prefs['dismissed_anomalies'] = array_values(array_unique([...$dismissed, ...$selected]));

            return $prefs;
        });

        return back()->with('status', 'Anomali disingkirkan. Transaksi tetap tersimpan.');
    }

    public function approve(
        Request $request,
        ReconciliationMatch $reconciliationMatch,
        ReconciliationService $reconciliation,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $reconciliationMatch);

        $targetId = (int) ($request->input('target_transaction_id') ?: ($reconciliationMatch->matched_transaction_id ?? 0));
        $reconciliation->approveMatch($user, $reconciliationMatch, $targetId, $request);

        return back()->with('status', 'Match approved and evidence linked.');
    }

    public function createNew(
        Request $request,
        ReconciliationMatch $reconciliationMatch,
        ReconciliationService $reconciliation,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $reconciliationMatch);

        $reconciliation->createNewFromMatch($user, $reconciliationMatch, null, $request);

        return back()->with('status', 'New candidate transaction created from held match.');
    }

    public function reject(
        Request $request,
        ReconciliationMatch $reconciliationMatch,
        ReconciliationService $reconciliation,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $reconciliationMatch);

        $reconciliation->rejectMatch($user, $reconciliationMatch, $request);

        return back()->with('status', 'Duplicate candidate rejected.');
    }

    public function linkTransfer(
        Request $request,
        InternalTransferMatcher $matcher,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'outgoing_id' => ['required', 'integer'],
            'incoming_id' => ['required', 'integer'],
        ]);

        $outgoing = Transaction::query()->forOwner($user)->findOrFail((int) $validated['outgoing_id']);
        $incoming = Transaction::query()->forOwner($user)->findOrFail((int) $validated['incoming_id']);

        $linked = $matcher->linkUnpostedPair($user, $outgoing, $incoming);

        return $linked
            ? back()->with('status', 'Pasangan transfer internal berhasil ditautkan.')
            : back()->withErrors(['reconciliation' => 'Pasangan transfer tidak dapat ditautkan (pastikan 2 akun berbeda & belum posted).']);
    }
}

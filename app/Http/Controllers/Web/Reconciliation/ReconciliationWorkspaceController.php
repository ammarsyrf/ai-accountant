<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Reconciliation;

use App\Domains\Reconciliation\Models\ReconciliationMatch;
use App\Domains\Reconciliation\Services\ReconciliationService;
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

        $matches = ReconciliationMatch::query()
            ->with('extractionItem')
            ->forOwner($user)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return Inertia::render('Reconciliation/Index', [
            'matches' => ReconciliationMatchResource::collection($matches)->resolve($request),
        ]);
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
}

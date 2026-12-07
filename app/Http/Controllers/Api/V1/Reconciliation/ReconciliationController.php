<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reconciliation;

use App\Domains\AI\Models\ExtractionItem;
use App\Domains\Reconciliation\Models\ReconciliationMatch;
use App\Domains\Reconciliation\Services\ReconciliationService;
use App\Http\Controllers\Controller;
use App\Http\Resources\Reconciliation\ReconciliationMatchResource;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ReconciliationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', ReconciliationMatch::class);

        $query = ReconciliationMatch::query()
            ->with('extractionItem')
            ->forOwner($user)
            ->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        $perPage = min(100, max(1, (int) $request->integer('per_page', 25)));
        $paginator = $query->paginate($perPage);

        return ApiResponse::success([
            'items' => ReconciliationMatchResource::collection($paginator->items())->resolve($request),
        ], [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function evaluateItem(
        Request $request,
        ExtractionItem $extractionItem,
        ReconciliationService $reconciliation,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('create', ReconciliationMatch::class);

        if ($extractionItem->user_id !== $user->id) {
            return ApiResponse::error('This action is unauthorized.', [], 403);
        }

        $validated = $request->validate([
            'financial_account_id' => ['nullable', 'integer'],
        ]);

        $match = $reconciliation->evaluateExtractionItem(
            owner: $user,
            item: $extractionItem,
            financialAccountId: isset($validated['financial_account_id']) ? (int) $validated['financial_account_id'] : null,
            request: $request,
        );

        return ApiResponse::success([
            'item' => (new ReconciliationMatchResource($match->load('extractionItem')))->resolve($request),
        ], status: 201);
    }

    public function approve(
        Request $request,
        ReconciliationMatch $reconciliationMatch,
        ReconciliationService $reconciliation,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $reconciliationMatch);

        $validated = $request->validate([
            'target_transaction_id' => ['required', 'integer'],
        ]);

        $updated = $reconciliation->approveMatch(
            owner: $user,
            match: $reconciliationMatch,
            targetTransactionId: (int) $validated['target_transaction_id'],
            request: $request,
        );

        return ApiResponse::success([
            'item' => (new ReconciliationMatchResource($updated->load('extractionItem')))->resolve($request),
        ]);
    }

    public function createNew(
        Request $request,
        ReconciliationMatch $reconciliationMatch,
        ReconciliationService $reconciliation,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $reconciliationMatch);

        $validated = $request->validate([
            'financial_account_id' => ['nullable', 'integer'],
        ]);

        $updated = $reconciliation->createNewFromMatch(
            owner: $user,
            match: $reconciliationMatch,
            financialAccountId: isset($validated['financial_account_id']) ? (int) $validated['financial_account_id'] : null,
            request: $request,
        );

        return ApiResponse::success([
            'item' => (new ReconciliationMatchResource($updated->load('extractionItem')))->resolve($request),
        ]);
    }

    public function reject(
        Request $request,
        ReconciliationMatch $reconciliationMatch,
        ReconciliationService $reconciliation,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $reconciliationMatch);

        $updated = $reconciliation->rejectMatch($user, $reconciliationMatch, $request);

        return ApiResponse::success([
            'item' => (new ReconciliationMatchResource($updated->load('extractionItem')))->resolve($request),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Accounting\Services\LedgerPostingService;
use App\Domains\Accounting\Services\ReversalService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\ReverseJournalEntryRequest;
use App\Http\Requests\Accounting\StoreJournalEntryRequest;
use App\Http\Resources\Accounting\JournalEntryResource;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class JournalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', JournalEntry::class);

        $perPage = max(1, min(50, $request->integer('per_page', 20)));

        $query = JournalEntry::query()
            ->forOwner($user)
            ->with(['lines.account', 'period'])
            ->latest('entry_date')
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        $paginator = $query->paginate($perPage);

        return ApiResponse::success(
            data: ['items' => JournalEntryResource::collection($paginator->items())->resolve($request)],
            meta: [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        );
    }

    public function store(StoreJournalEntryRequest $request, LedgerPostingService $postingService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $entry = $postingService->post($user, $request->toPostJournalData());

        return ApiResponse::success(
            data: ['journal' => JournalEntryResource::make($entry)->resolve($request)],
            status: 201,
        );
    }

    public function show(Request $request, JournalEntry $journalEntry): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $journalEntry);

        $journalEntry->loadMissing(['lines.account', 'period']);

        return ApiResponse::success([
            'journal' => JournalEntryResource::make($journalEntry)->resolve($request),
        ]);
    }

    public function reverse(
        ReverseJournalEntryRequest $request,
        JournalEntry $journalEntry,
        ReversalService $reversalService,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $reversalDate = isset($validated['reversal_date'])
            ? CarbonImmutable::createFromFormat('Y-m-d', $validated['reversal_date'], 'UTC')->startOfDay()
            : null;

        $reversal = $reversalService->reverse(
            owner: $user,
            original: $journalEntry,
            reason: (string) $validated['reason'],
            reversalDate: $reversalDate,
            idempotencyKey: $validated['idempotency_key'] ?? null,
        );

        return ApiResponse::success(
            data: ['journal' => JournalEntryResource::make($reversal)->resolve($request)],
            status: 201,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Transactions;

use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\TransactionPostingService;
use App\Domains\Transactions\Services\TransactionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transactions\ReverseTransactionRequest;
use App\Http\Requests\Transactions\StoreTransactionRequest;
use App\Http\Requests\Transactions\UpdateTransactionRequest;
use App\Http\Resources\Transactions\TransactionResource;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class TransactionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', Transaction::class);

        $perPage = max(1, min(50, $request->integer('per_page', 20)));

        $query = Transaction::query()
            ->forOwner($user)
            ->with(['financialAccount', 'destinationFinancialAccount', 'category', 'merchant', 'sources'])
            ->latest('transaction_date')
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('transaction_type')) {
            $query->where('transaction_type', $request->string('transaction_type')->toString());
        }

        $paginator = $query->paginate($perPage);

        return ApiResponse::success(
            data: ['items' => TransactionResource::collection($paginator->items())->resolve($request)],
            meta: [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        );
    }

    public function store(StoreTransactionRequest $request, TransactionService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $transaction = $service->createManual($user, [
            'transaction_type' => TransactionType::from($validated['transaction_type']),
            'transaction_date' => $validated['transaction_date'],
            'description' => $validated['description'],
            'amount' => (string) $validated['amount'],
            'financial_account_id' => (int) $validated['financial_account_id'],
            'destination_financial_account_id' => isset($validated['destination_financial_account_id'])
                ? (int) $validated['destination_financial_account_id']
                : null,
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'merchant_name' => $validated['merchant_name'] ?? null,
            'external_reference' => $validated['external_reference'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'auto_post' => (bool) ($validated['auto_post'] ?? false),
        ]);

        return ApiResponse::success(
            data: ['transaction' => TransactionResource::make($transaction)->resolve($request)],
            status: 201,
        );
    }

    public function show(Request $request, Transaction $transaction): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $transaction);

        $transaction->loadMissing([
            'financialAccount',
            'destinationFinancialAccount',
            'category',
            'merchant',
            'sources',
            'journalEntries.lines.account',
        ]);

        return ApiResponse::success([
            'transaction' => TransactionResource::make($transaction)->resolve($request),
        ]);
    }

    public function update(UpdateTransactionRequest $request, Transaction $transaction, TransactionService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $updated = $service->updateUnposted($user, $transaction, $request->validated());

        return ApiResponse::success([
            'transaction' => TransactionResource::make($updated)->resolve($request),
        ]);
    }

    public function confirm(Request $request, Transaction $transaction, TransactionService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $transaction);

        $confirmed = $service->confirm($user, $transaction);

        return ApiResponse::success([
            'transaction' => TransactionResource::make($confirmed)->resolve($request),
        ]);
    }

    public function post(Request $request, Transaction $transaction, TransactionPostingService $postingService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('post', $transaction);

        $posted = $postingService->post($user, $transaction);

        return ApiResponse::success([
            'transaction' => TransactionResource::make($posted)->resolve($request),
        ]);
    }

    public function reverse(
        ReverseTransactionRequest $request,
        Transaction $transaction,
        TransactionPostingService $postingService,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $reversed = $postingService->reverse($user, $transaction, $request->string('reason')->toString());

        return ApiResponse::success([
            'transaction' => TransactionResource::make($reversed)->resolve($request),
        ]);
    }

    public function exclude(Request $request, Transaction $transaction, TransactionService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $transaction);

        $excluded = $service->exclude($user, $transaction);

        return ApiResponse::success([
            'transaction' => TransactionResource::make($excluded)->resolve($request),
        ]);
    }
}

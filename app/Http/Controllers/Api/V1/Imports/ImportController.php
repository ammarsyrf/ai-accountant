<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Imports;

use App\Domains\Imports\Models\ImportBatch;
use App\Domains\Imports\Services\CsvImportService;
use App\Http\Controllers\Controller;
use App\Http\Resources\Imports\ImportBatchResource;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ImportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', ImportBatch::class);

        $batches = ImportBatch::query()
            ->forOwner($user)
            ->orderByDesc('id')
            ->paginate(min(100, max(1, (int) $request->integer('per_page', 25))));

        return ApiResponse::success([
            'items' => ImportBatchResource::collection($batches->items())->resolve($request),
        ], [
            'current_page' => $batches->currentPage(),
            'last_page' => $batches->lastPage(),
            'per_page' => $batches->perPage(),
            'total' => $batches->total(),
        ]);
    }

    public function store(Request $request, CsvImportService $imports): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('create', ImportBatch::class);

        $validated = $request->validate([
            'source_account_id' => ['nullable', 'integer'],
            'opening_balance_amount' => ['nullable', 'string', 'max:32'],
            'opening_balance_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $batch = $imports->createBatch(
            owner: $user,
            sourceAccountId: isset($validated['source_account_id']) ? (int) $validated['source_account_id'] : null,
            openingBalanceAmount: $validated['opening_balance_amount'] ?? null,
            openingBalanceDate: $validated['opening_balance_date'] ?? null,
            request: $request,
        );

        return ApiResponse::success([
            'item' => (new ImportBatchResource($batch))->resolve($request),
        ], status: 201);
    }

    public function show(Request $request, ImportBatch $importBatch): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $importBatch);

        return ApiResponse::success([
            'item' => (new ImportBatchResource($importBatch->load('rows')))->resolve($request),
        ]);
    }

    public function upload(Request $request, ImportBatch $importBatch, CsvImportService $imports): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $importBatch);

        $validated = $request->validate([
            'file' => ['required', 'file'],
        ]);

        $updated = $imports->uploadCsv($user, $importBatch, $validated['file'], $request);

        return ApiResponse::success([
            'item' => (new ImportBatchResource($updated))->resolve($request),
        ]);
    }

    public function preview(Request $request, ImportBatch $importBatch, CsvImportService $imports): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $importBatch);

        $limit = (int) $request->integer('limit', 25);

        return ApiResponse::success($imports->preview($user, $importBatch, $limit));
    }

    public function mapping(Request $request, ImportBatch $importBatch, CsvImportService $imports): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $importBatch);

        $validated = $request->validate([
            'date' => ['required', 'string', 'max:128'],
            'description' => ['required', 'string', 'max:128'],
            'amount' => ['required', 'string', 'max:128'],
            'type' => ['nullable', 'string', 'max:128'],
            'reference' => ['nullable', 'string', 'max:128'],
            'merchant' => ['nullable', 'string', 'max:128'],
        ]);

        $updated = $imports->saveMapping($user, $importBatch, $validated, $request);

        return ApiResponse::success([
            'item' => (new ImportBatchResource($updated))->resolve($request),
        ]);
    }

    public function validateBatch(Request $request, ImportBatch $importBatch, CsvImportService $imports): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $importBatch);

        $updated = $imports->validateBatch($user, $importBatch);

        return ApiResponse::success([
            'item' => (new ImportBatchResource($updated->load('rows')))->resolve($request),
        ]);
    }

    public function commit(Request $request, ImportBatch $importBatch, CsvImportService $imports): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $importBatch);

        $validated = $request->validate([
            'auto_post' => ['nullable', 'boolean'],
        ]);

        $updated = $imports->commitBatch(
            owner: $user,
            batch: $importBatch,
            autoPost: (bool) ($validated['auto_post'] ?? false),
            request: $request,
        );

        return ApiResponse::success([
            'item' => (new ImportBatchResource($updated->load('rows')))->resolve($request),
        ]);
    }

    public function cancel(Request $request, ImportBatch $importBatch, CsvImportService $imports): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $importBatch);

        $updated = $imports->cancelBatch($user, $importBatch, $request);

        return ApiResponse::success([
            'item' => (new ImportBatchResource($updated))->resolve($request),
        ]);
    }
}

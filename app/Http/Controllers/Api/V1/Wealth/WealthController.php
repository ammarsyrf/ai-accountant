<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Wealth;

use App\Domains\Wealth\Enums\AssetType;
use App\Domains\Wealth\Enums\LiabilityType;
use App\Domains\Wealth\Enums\ValuationMethod;
use App\Domains\Wealth\Models\Asset;
use App\Domains\Wealth\Models\Liability;
use App\Domains\Wealth\Services\AssetService;
use App\Domains\Wealth\Services\LiabilityService;
use App\Domains\Wealth\Services\NetWorthService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Wealth\StoreAssetRequest;
use App\Http\Requests\Wealth\StoreAssetValuationRequest;
use App\Http\Requests\Wealth\StoreLiabilityRequest;
use App\Http\Requests\Wealth\StoreLiabilitySnapshotRequest;
use App\Http\Requests\Wealth\UpdateAssetRequest;
use App\Http\Resources\Wealth\AssetResource;
use App\Http\Resources\Wealth\AssetValuationResource;
use App\Http\Resources\Wealth\LiabilityResource;
use App\Http\Resources\Wealth\LiabilitySnapshotResource;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class WealthController extends Controller
{
    public function overview(Request $request, NetWorthService $netWorth): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success([
            'summary' => $netWorth->calculateAsOf($user),
        ]);
    }

    public function assets(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', Asset::class);

        $assets = Asset::query()
            ->forOwner($user)
            ->with('valuations')
            ->orderBy('name')
            ->get();

        return ApiResponse::success([
            'items' => AssetResource::collection($assets)->resolve($request),
        ]);
    }

    public function storeAsset(StoreAssetRequest $request, AssetService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $asset = $service->create($user, [
            'name' => $validated['name'],
            'asset_type' => AssetType::from($validated['asset_type']),
            'acquisition_date' => $validated['acquisition_date'],
            'acquisition_cost' => (string) $validated['acquisition_cost'],
            'chart_of_account_id' => isset($validated['chart_of_account_id']) ? (int) $validated['chart_of_account_id'] : null,
            'description' => $validated['description'] ?? null,
        ]);

        return ApiResponse::success(
            data: ['asset' => AssetResource::make($asset)->resolve($request)],
            status: 201,
        );
    }

    public function updateAsset(UpdateAssetRequest $request, Asset $asset, AssetService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $updated = $service->update($user, $asset, $request->validated());

        return ApiResponse::success([
            'asset' => AssetResource::make($updated)->resolve($request),
        ]);
    }

    public function storeAssetValuation(
        StoreAssetValuationRequest $request,
        Asset $asset,
        AssetService $service,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $valuation = $service->addValuation($user, $asset, [
            'valuation_date' => $validated['valuation_date'],
            'value' => (string) $validated['value'],
            'valuation_method' => isset($validated['valuation_method'])
                ? ValuationMethod::from($validated['valuation_method'])
                : ValuationMethod::Manual,
            'source' => $validated['source'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        return ApiResponse::success(
            data: ['valuation' => AssetValuationResource::make($valuation)->resolve($request)],
            status: 201,
        );
    }

    public function liabilities(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', Liability::class);

        $liabilities = Liability::query()
            ->forOwner($user)
            ->with('snapshots')
            ->orderBy('name')
            ->get();

        return ApiResponse::success([
            'items' => LiabilityResource::collection($liabilities)->resolve($request),
        ]);
    }

    public function storeLiability(StoreLiabilityRequest $request, LiabilityService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $liability = $service->create($user, [
            'name' => $validated['name'],
            'liability_type' => LiabilityType::from($validated['liability_type']),
            'original_amount' => (string) $validated['original_amount'],
            'outstanding_amount' => isset($validated['outstanding_amount']) ? (string) $validated['outstanding_amount'] : null,
            'start_date' => $validated['start_date'],
            'due_date' => $validated['due_date'] ?? null,
            'chart_of_account_id' => isset($validated['chart_of_account_id']) ? (int) $validated['chart_of_account_id'] : null,
            'description' => $validated['description'] ?? null,
        ]);

        return ApiResponse::success(
            data: ['liability' => LiabilityResource::make($liability)->resolve($request)],
            status: 201,
        );
    }

    public function storeLiabilitySnapshot(
        StoreLiabilitySnapshotRequest $request,
        Liability $liability,
        LiabilityService $service,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $snapshot = $service->addSnapshot($user, $liability, [
            'snapshot_date' => $validated['snapshot_date'],
            'outstanding_amount' => (string) $validated['outstanding_amount'],
            'source' => $validated['source'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        return ApiResponse::success(
            data: ['snapshot' => LiabilitySnapshotResource::make($snapshot)->resolve($request)],
            status: 201,
        );
    }

    public function netWorthHistory(Request $request, NetWorthService $netWorth): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success([
            'items' => $netWorth->history($user),
        ]);
    }
}

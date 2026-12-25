<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Wealth;

use App\Domains\Wealth\Enums\AssetType;
use App\Domains\Wealth\Enums\LiabilityType;
use App\Domains\Wealth\Enums\ValuationMethod;
use App\Domains\Wealth\Models\Asset;
use App\Domains\Wealth\Models\Liability;
use App\Domains\Wealth\Services\AssetService;
use App\Domains\Wealth\Services\InvestmentPortfolioService;
use App\Domains\Wealth\Services\LiabilityService;
use App\Domains\Wealth\Services\NetWorthService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Wealth\StoreAssetRequest;
use App\Http\Requests\Wealth\StoreAssetValuationRequest;
use App\Http\Requests\Wealth\StoreLiabilityRequest;
use App\Http\Requests\Wealth\StoreLiabilitySnapshotRequest;
use App\Http\Resources\Wealth\AssetResource;
use App\Http\Resources\Wealth\LiabilityResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class WealthWorkspaceController extends Controller
{
    public function index(Request $request, NetWorthService $netWorth): Response
    {
        /** @var User $user */
        $user = $request->user();

        $assets = Asset::query()->forOwner($user)->with('valuations')->orderBy('name')->get();
        $liabilities = Liability::query()->forOwner($user)->with('snapshots')->orderBy('name')->get();

        $portfolioService = app(InvestmentPortfolioService::class);

        return Inertia::render('Wealth/Index', [
            'summary' => $netWorth->calculateAsOf($user),
            'history' => $netWorth->history($user),
            'assets' => AssetResource::collection($assets)->resolve($request),
            'liabilities' => LiabilityResource::collection($liabilities)->resolve($request),
            'investmentPortfolio' => $portfolioService->portfolioForOwner($user),
            'investmentTransactions' => $portfolioService->transactionHistoryForOwner($user),
            'assetTypes' => array_map(static fn (AssetType $t): string => $t->value, AssetType::cases()),
            'liabilityTypes' => array_map(static fn (LiabilityType $t): string => $t->value, LiabilityType::cases()),
            'valuationMethods' => array_map(static fn (ValuationMethod $m): string => $m->value, ValuationMethod::cases()),
            'todayUtc' => now()->utc()->toDateString(),
        ]);
    }

    public function storeAsset(StoreAssetRequest $request, AssetService $service): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $asset = $service->create($user, [
            'name' => $validated['name'],
            'asset_type' => AssetType::from($validated['asset_type']),
            'acquisition_date' => $validated['acquisition_date'],
            'acquisition_cost' => (string) $validated['acquisition_cost'],
            'description' => $validated['description'] ?? null,
        ]);

        return back()->with('status', "Asset {$asset->name} added.");
    }

    public function storeAssetValuation(
        StoreAssetValuationRequest $request,
        Asset $asset,
        AssetService $service,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $service->addValuation($user, $asset, [
            'valuation_date' => $validated['valuation_date'],
            'value' => (string) $validated['value'],
            'valuation_method' => isset($validated['valuation_method'])
                ? ValuationMethod::from($validated['valuation_method'])
                : ValuationMethod::Manual,
            'source' => $validated['source'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        return back()->with('status', 'Asset valuation recorded.');
    }

    public function storeLiability(StoreLiabilityRequest $request, LiabilityService $service): RedirectResponse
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
            'description' => $validated['description'] ?? null,
        ]);

        return back()->with('status', "Liability {$liability->name} added.");
    }

    public function storeLiabilitySnapshot(
        StoreLiabilitySnapshotRequest $request,
        Liability $liability,
        LiabilityService $service,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $service->addSnapshot($user, $liability, [
            'snapshot_date' => $validated['snapshot_date'],
            'outstanding_amount' => (string) $validated['outstanding_amount'],
            'source' => $validated['source'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        return back()->with('status', 'Liability snapshot recorded.');
    }

    public function storeInvestmentTransaction(
        Request $request,
        InvestmentPortfolioService $portfolio,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'symbol' => ['required', 'string', 'max:32'],
            'name' => ['nullable', 'string', 'max:160'],
            'asset_class' => ['nullable', 'in:stock,mutual_fund,bond,gold,crypto,other'],
            'platform' => ['nullable', 'string', 'max:80'],
            'currency_code' => ['nullable', 'string', 'size:3'],
            'transaction_type' => ['required', 'in:buy,sell,dividend'],
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'units' => ['nullable', 'numeric', 'gte:0'],
            'unit_price' => ['nullable', 'numeric', 'gte:0'],
            'gross_amount' => ['nullable', 'numeric', 'gt:0'],
            'fee_amount' => ['nullable', 'numeric', 'gte:0'],
            'source_reference' => ['nullable', 'string', 'max:191'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $portfolio->recordTransaction($user, $validated);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['investment' => $e->getMessage()]);
        }

        return back()->with('status', 'Transaksi investasi berhasil dicatat.');
    }

    public function updateInvestmentPrice(
        Request $request,
        int $holdingId,
        InvestmentPortfolioService $portfolio,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'price' => ['required', 'numeric', 'gte:0'],
            'price_date' => ['required', 'date_format:Y-m-d'],
            'price_source' => ['nullable', 'in:manual,imported'],
        ]);

        try {
            $portfolio->updatePrice(
                $user,
                $holdingId,
                (string) $validated['price'],
                $validated['price_date'],
                $validated['price_source'] ?? 'manual',
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['investment' => $e->getMessage()]);
        }

        return back()->with('status', 'Valuasi harga investasi diperbarui.');
    }
}

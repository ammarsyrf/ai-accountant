<?php

declare(strict_types=1);

use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Domains\Transactions\Services\TransactionBootstrapper;
use App\Domains\Wealth\Models\Asset;
use App\Domains\Wealth\Models\Liability;
use App\Models\User;

it('tracks asset valuations, liability snapshots, and reconciles net worth accurately', function (): void {
    $owner = User::factory()->create();
    app(TransactionBootstrapper::class)->bootstrapOwner($owner);

    // Liquid bank account: 10,000,000.00
    app(FinancialAccountService::class)->create($owner, [
        'name' => 'BCA Main',
        'account_type' => FinancialAccountType::Bank,
        'opening_balance' => '10000000.00',
        'opening_balance_date' => '2026-12-01',
    ]);

    // Non-cash asset: 25,000,000.00 -> revalued to 22,000,000.00
    $assetRes = $this->actingAs($owner)->postJson('/api/v1/wealth/assets', [
        'name' => 'Motorcycle',
        'asset_type' => 'vehicle',
        'acquisition_date' => '2026-12-01',
        'acquisition_cost' => '25000000.00',
    ])->assertCreated();

    $assetId = $assetRes->json('data.asset.id');

    $this->actingAs($owner)->postJson("/api/v1/wealth/assets/{$assetId}/valuations", [
        'valuation_date' => '2026-12-07',
        'value' => '22000000.00',
        'valuation_method' => 'market',
        'source' => 'market_listing',
    ])->assertCreated();

    // Liability: 8,000,000.00 -> snapshot 6,500,000.00
    $liabRes = $this->actingAs($owner)->postJson('/api/v1/wealth/liabilities', [
        'name' => 'Vehicle Loan',
        'liability_type' => 'loan',
        'original_amount' => '8000000.00',
        'start_date' => '2026-12-01',
    ])->assertCreated();

    $liabId = $liabRes->json('data.liability.id');

    $this->actingAs($owner)->postJson("/api/v1/wealth/liabilities/{$liabId}/snapshots", [
        'snapshot_date' => '2026-12-07',
        'outstanding_amount' => '6500000.00',
        'source' => 'statement',
    ])->assertCreated();

    // Net worth = (10,000,000 + 22,000,000) - 6,500,000 = 25,500,000.00
    $this->actingAs($owner)->getJson('/api/v1/wealth/overview')
        ->assertOk()
        ->assertJsonPath('data.summary.liquid_accounts', '10000000.00')
        ->assertJsonPath('data.summary.tracked_assets', '22000000.00')
        ->assertJsonPath('data.summary.total_assets', '32000000.00')
        ->assertJsonPath('data.summary.total_liabilities', '6500000.00')
        ->assertJsonPath('data.summary.net_worth', '25500000.00');

    // History includes 2026-12-01 (10M + 25M - 8M = 27M) and 2026-12-07 (25.5M)
    $history = $this->actingAs($owner)->getJson('/api/v1/wealth/net-worth/history')->assertOk();
    $items = collect($history->json('data.items'))->keyBy('as_of_date');

    expect($items->get('2026-12-01')['net_worth'])->toBe('27000000.00')
        ->and($items->get('2026-12-07')['net_worth'])->toBe('25500000.00');
});

it('prevents double-counting bank, cash, and e-wallet accounts as separate assets', function (): void {
    $owner = User::factory()->create();
    app(TransactionBootstrapper::class)->bootstrapOwner($owner);

    $bankCoa = ChartOfAccount::query()->forOwner($owner)->where('code', '1120')->firstOrFail();
    $ewalletCoa = ChartOfAccount::query()->forOwner($owner)->where('code', '1130')->firstOrFail();

    $this->actingAs($owner)->postJson('/api/v1/wealth/assets', [
        'name' => 'Duplicate Bank Account',
        'asset_type' => 'other',
        'acquisition_date' => '2026-12-01',
        'acquisition_cost' => '5000000.00',
        'chart_of_account_id' => $bankCoa->id,
    ])->assertStatus(422);

    $this->actingAs($owner)->postJson('/api/v1/wealth/assets', [
        'name' => 'Duplicate E-Wallet',
        'asset_type' => 'other',
        'acquisition_date' => '2026-12-01',
        'acquisition_cost' => '1000000.00',
        'chart_of_account_id' => $ewalletCoa->id,
    ])->assertStatus(422);

    expect(Asset::query()->forOwner($owner)->count())->toBe(0)
        ->and(Liability::query()->forOwner($owner)->count())->toBe(0);
});

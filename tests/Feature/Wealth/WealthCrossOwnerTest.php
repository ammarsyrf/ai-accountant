<?php

declare(strict_types=1);

use App\Domains\Transactions\Services\TransactionBootstrapper;
use App\Domains\Wealth\Enums\AssetType;
use App\Domains\Wealth\Enums\LiabilityType;
use App\Domains\Wealth\Services\AssetService;
use App\Domains\Wealth\Services\LiabilityService;
use App\Models\User;

it('blocks cross-owner access to assets, valuations, liabilities, and snapshots', function (): void {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    app(TransactionBootstrapper::class)->bootstrapOwner($userA);
    app(TransactionBootstrapper::class)->bootstrapOwner($userB);

    $assetB = app(AssetService::class)->create($userB, [
        'name' => 'Owner B Asset',
        'asset_type' => AssetType::Electronics,
        'acquisition_date' => '2026-12-01',
        'acquisition_cost' => '15000000.00',
    ]);

    $liabB = app(LiabilityService::class)->create($userB, [
        'name' => 'Owner B Loan',
        'liability_type' => LiabilityType::Loan,
        'original_amount' => '5000000.00',
        'start_date' => '2026-12-01',
    ]);

    $this->actingAs($userA)->patchJson("/api/v1/wealth/assets/{$assetB->id}", ['name' => 'Hack'])->assertForbidden();
    $this->actingAs($userA)->postJson("/api/v1/wealth/assets/{$assetB->id}/valuations", [
        'valuation_date' => '2026-12-07',
        'value' => '1.00',
    ])->assertForbidden();

    $this->actingAs($userA)->postJson("/api/v1/wealth/liabilities/{$liabB->id}/snapshots", [
        'snapshot_date' => '2026-12-07',
        'outstanding_amount' => '0.00',
    ])->assertForbidden();
});

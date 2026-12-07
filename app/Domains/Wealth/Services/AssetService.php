<?php

declare(strict_types=1);

namespace App\Domains\Wealth\Services;

use App\Domains\Accounting\Exceptions\LedgerException;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Wealth\Enums\AssetType;
use App\Domains\Wealth\Enums\ValuationMethod;
use App\Domains\Wealth\Models\Asset;
use App\Domains\Wealth\Models\AssetValuation;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Illuminate\Support\Facades\DB;

final class AssetService
{
    /**
     * Liquid cash/bank/e-wallet CoA codes tracked exclusively by financial_accounts.
     *
     * @var list<string>
     */
    private const LIQUID_COA_CODES = ['1110', '1120', '1130', '1200'];

    public function __construct(
        private readonly AccountingBootstrapper $accountingBootstrapper,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{
     *     name: string,
     *     asset_type: AssetType,
     *     acquisition_date: string,
     *     acquisition_cost: string,
     *     chart_of_account_id?: ?int,
     *     description?: ?string,
     * }  $data
     */
    public function create(User $owner, array $data): Asset
    {
        $cost = MoneyDecimal::of($data['acquisition_cost']);
        if ($cost->isNegative()) {
            throw new LedgerException('Acquisition cost cannot be negative.');
        }

        return DB::transaction(function () use ($owner, $data, $cost): Asset {
            if (! ChartOfAccount::query()->forOwner($owner)->exists()) {
                $this->accountingBootstrapper->bootstrapOwner($owner);
            }

            $assetType = $data['asset_type'];
            $coaId = $data['chart_of_account_id'] ?? null;

            $coa = $coaId !== null
                ? ChartOfAccount::query()->forOwner($owner)->whereKey($coaId)->first()
                : ChartOfAccount::query()->forOwner($owner)->where('code', $assetType->defaultCoaCode())->first();

            if (! $coa instanceof ChartOfAccount || ! $coa->is_active) {
                throw new LedgerException('Selected chart of account is invalid or inactive.');
            }

            if (in_array($coa->code, self::LIQUID_COA_CODES, true)) {
                throw new LedgerException('Bank, cash, and e-wallet accounts must be managed under financial accounts, not separate assets.');
            }

            $linkedToFinancialAccount = FinancialAccount::query()
                ->forOwner($owner)
                ->where('chart_of_account_id', $coa->id)
                ->where('is_active', true)
                ->exists();

            if ($linkedToFinancialAccount) {
                throw new LedgerException('This chart of account is already tracked by an active financial account.');
            }

            $asset = Asset::query()->create([
                'user_id' => $owner->id,
                'chart_of_account_id' => $coa->id,
                'name' => trim($data['name']),
                'asset_type' => $assetType,
                'acquisition_date' => $data['acquisition_date'],
                'acquisition_cost' => $cost->toDatabaseString(),
                'currency_code' => (string) config('accountant.base_currency', 'IDR'),
                'description' => isset($data['description']) ? trim((string) $data['description']) : null,
                'is_active' => true,
            ]);

            AssetValuation::query()->create([
                'asset_id' => $asset->id,
                'valuation_date' => $data['acquisition_date'],
                'value' => $cost->toDatabaseString(),
                'currency_code' => $asset->currency_code,
                'valuation_method' => ValuationMethod::Cost,
                'source' => 'acquisition',
            ]);

            $this->audit->record(
                action: 'asset.created',
                actor: $owner,
                auditable: $asset,
                newValues: [
                    'name' => $asset->name,
                    'asset_type' => $asset->asset_type->value,
                    'acquisition_cost' => $asset->acquisition_cost,
                ],
            );

            return $asset->load('valuations');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $owner, Asset $asset, array $data): Asset
    {
        if (! $asset->isOwnedBy($owner)) {
            throw new LedgerException('You do not own this asset.');
        }

        $old = [
            'name' => $asset->name,
            'description' => $asset->description,
            'is_active' => $asset->is_active,
        ];

        $asset->fill(array_intersect_key($data, array_flip(['name', 'description', 'is_active'])))->save();

        $this->audit->record(
            action: 'asset.updated',
            actor: $owner,
            auditable: $asset,
            oldValues: $old,
            newValues: [
                'name' => $asset->name,
                'description' => $asset->description,
                'is_active' => $asset->is_active,
            ],
        );

        return $asset->fresh('valuations') ?? $asset;
    }

    /**
     * @param  array{
     *     valuation_date: string,
     *     value: string,
     *     valuation_method?: ?ValuationMethod,
     *     source?: ?string,
     *     notes?: ?string,
     * }  $data
     */
    public function addValuation(User $owner, Asset $asset, array $data): AssetValuation
    {
        if (! $asset->isOwnedBy($owner)) {
            throw new LedgerException('You do not own this asset.');
        }

        $value = MoneyDecimal::of($data['value']);
        if ($value->isNegative()) {
            throw new LedgerException('Asset valuation cannot be negative.');
        }

        $valuation = AssetValuation::query()->create([
            'asset_id' => $asset->id,
            'valuation_date' => $data['valuation_date'],
            'value' => $value->toDatabaseString(),
            'currency_code' => $asset->currency_code,
            'valuation_method' => $data['valuation_method'] ?? ValuationMethod::Manual,
            'source' => isset($data['source']) ? trim((string) $data['source']) : null,
            'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
        ]);

        $this->audit->record(
            action: 'asset.valuation_added',
            actor: $owner,
            auditable: $asset,
            newValues: [
                'valuation_date' => $valuation->valuation_date->toDateString(),
                'value' => $valuation->value,
                'valuation_method' => $valuation->valuation_method->value,
            ],
        );

        return $valuation;
    }
}

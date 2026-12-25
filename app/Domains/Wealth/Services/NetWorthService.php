<?php

declare(strict_types=1);

namespace App\Domains\Wealth\Services;

use App\Domains\Accounting\Enums\JournalStatus;
use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Accounting\Models\JournalLine;
use App\Domains\Accounting\Services\FxRateService;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Wealth\Enums\LiabilityStatus;
use App\Domains\Wealth\Models\Asset;
use App\Domains\Wealth\Models\AssetValuation;
use App\Domains\Wealth\Models\Liability;
use App\Domains\Wealth\Models\LiabilitySnapshot;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class NetWorthService
{
    public function __construct(
        private readonly FxRateService $fx,
    ) {}

    /**
     * @return array{
     *     as_of_date: string,
     *     currency_code: string,
     *     liquid_accounts: string,
     *     tracked_assets: string,
     *     total_assets: string,
     *     total_liabilities: string,
     *     net_worth: string,
     *     is_complete: bool,
     *     missing_count: int,
     *     unconverted_by_currency: array<string, string>,
     * }
     */
    public function calculateAsOf(User $owner, ?CarbonInterface $asOfDate = null): array
    {
        $dateString = ($asOfDate ?? now()->utc())->toDateString();
        $baseCurrency = $this->fx->resolveBaseCurrency($owner);

        // Sum distinct ChartOfAccount balances linked to liquid FinancialAccounts to avoid double-counting.
        $liquidCoaIds = FinancialAccount::query()
            ->forOwner($owner)
            ->where('is_active', true)
            ->where('account_type', '!=', FinancialAccountType::Card->value)
            ->distinct()
            ->pluck('chart_of_account_id')
            ->all();

        $liquidTotal = MoneyDecimal::zero();

        if ($liquidCoaIds !== []) {
            $row = JournalLine::query()
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->where('journal_entries.user_id', $owner->id)
                ->whereIn('journal_entries.status', [JournalStatus::Posted->value, JournalStatus::Reversed->value])
                ->whereDate('journal_entries.entry_date', '<=', $dateString)
                ->whereIn('journal_lines.chart_of_account_id', $liquidCoaIds)
                ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) AS total_debit, COALESCE(SUM(journal_lines.credit), 0) AS total_credit')
                ->first();

            $liquidTotal = MoneyDecimal::of((string) ($row->total_debit ?? '0.00'))
                ->minus(MoneyDecimal::of((string) ($row->total_credit ?? '0.00')));
        }

        $assetItems = [];
        $assets = Asset::query()
            ->forOwner($owner)
            ->where('is_active', true)
            ->whereDate('acquisition_date', '<=', $dateString)
            ->get();

        foreach ($assets as $asset) {
            $latestValuation = AssetValuation::query()
                ->where('asset_id', $asset->id)
                ->whereDate('valuation_date', '<=', $dateString)
                ->orderByDesc('valuation_date')
                ->orderByDesc('id')
                ->first(['value', 'currency_code', 'valuation_date']);

            $assetItems[] = [
                'amount' => $latestValuation !== null ? (string) $latestValuation->value : (string) $asset->acquisition_cost,
                'currency_code' => (string) ($latestValuation?->currency_code ?? $asset->currency_code ?? $baseCurrency),
                'date' => $latestValuation !== null ? substr((string) $latestValuation->valuation_date, 0, 10) : $dateString,
            ];
        }

        $assetAgg = $this->fx->aggregateToBase($assetItems, $baseCurrency);
        $trackedAssetsTotal = MoneyDecimal::of($assetAgg['converted_total']);

        $liabilityItems = [];
        $liabilities = Liability::query()
            ->forOwner($owner)
            ->where('status', '!=', LiabilityStatus::Closed->value)
            ->whereDate('start_date', '<=', $dateString)
            ->get();

        foreach ($liabilities as $liability) {
            $latestSnapshot = LiabilitySnapshot::query()
                ->where('liability_id', $liability->id)
                ->whereDate('snapshot_date', '<=', $dateString)
                ->orderByDesc('snapshot_date')
                ->orderByDesc('id')
                ->first(['outstanding_amount', 'currency_code', 'snapshot_date']);

            $liabilityItems[] = [
                'amount' => $latestSnapshot !== null ? (string) $latestSnapshot->outstanding_amount : (string) $liability->original_amount,
                'currency_code' => (string) ($latestSnapshot?->currency_code ?? $liability->currency_code ?? $baseCurrency),
                'date' => $latestSnapshot !== null ? substr((string) $latestSnapshot->snapshot_date, 0, 10) : $dateString,
            ];
        }

        $liabilityAgg = $this->fx->aggregateToBase($liabilityItems, $baseCurrency);
        $totalLiabilities = MoneyDecimal::of($liabilityAgg['converted_total']);
        $missingFx = $this->fx->mergeMissing([$assetAgg, $liabilityAgg]);

        $totalAssets = $liquidTotal->plus($trackedAssetsTotal);
        $netWorth = $totalAssets->minus($totalLiabilities);

        return [
            'as_of_date' => $dateString,
            'currency_code' => $baseCurrency,
            'liquid_accounts' => $liquidTotal->toDatabaseString(),
            'tracked_assets' => $trackedAssetsTotal->toDatabaseString(),
            'total_assets' => $totalAssets->toDatabaseString(),
            'total_liabilities' => $totalLiabilities->toDatabaseString(),
            'net_worth' => $netWorth->toDatabaseString(),
            'is_complete' => $missingFx['is_complete'],
            'missing_count' => $missingFx['missing_count'],
            'unconverted_by_currency' => $missingFx['unconverted_by_currency'],
        ];
    }

    /**
     * @return list<array{
     *     as_of_date: string,
     *     currency_code: string,
     *     liquid_accounts: string,
     *     tracked_assets: string,
     *     total_assets: string,
     *     total_liabilities: string,
     *     net_worth: string,
     * }>
     */
    public function history(User $owner, int $limit = 12): array
    {
        $assetDates = AssetValuation::query()
            ->join('assets', 'assets.id', '=', 'asset_valuations.asset_id')
            ->where('assets.user_id', $owner->id)
            ->pluck('asset_valuations.valuation_date')
            ->map(static fn ($d): string => substr((string) $d, 0, 10))
            ->all();

        $liabilityDates = LiabilitySnapshot::query()
            ->join('liabilities', 'liabilities.id', '=', 'liability_snapshots.liability_id')
            ->where('liabilities.user_id', $owner->id)
            ->pluck('liability_snapshots.snapshot_date')
            ->map(static fn ($d): string => substr((string) $d, 0, 10))
            ->all();

        $journalDates = JournalEntry::query()
            ->forOwner($owner)
            ->whereIn('status', [JournalStatus::Posted->value, JournalStatus::Reversed->value])
            ->pluck('entry_date')
            ->map(static fn ($d): string => substr((string) $d, 0, 10))
            ->all();

        $dates = array_values(array_unique([
            ...$assetDates,
            ...$liabilityDates,
            ...$journalDates,
            now()->utc()->toDateString(),
        ]));

        sort($dates);
        $dates = array_slice($dates, -max(1, min(30, $limit)));

        $series = [];
        foreach ($dates as $date) {
            $series[] = $this->calculateAsOf($owner, CarbonImmutable::createFromFormat('Y-m-d', $date, 'UTC'));
        }

        return $series;
    }
}

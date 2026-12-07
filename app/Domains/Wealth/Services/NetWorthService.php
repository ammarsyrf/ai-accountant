<?php

declare(strict_types=1);

namespace App\Domains\Wealth\Services;

use App\Domains\Accounting\Enums\JournalStatus;
use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Accounting\Models\JournalLine;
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
    /**
     * @return array{
     *     as_of_date: string,
     *     currency_code: string,
     *     liquid_accounts: string,
     *     tracked_assets: string,
     *     total_assets: string,
     *     total_liabilities: string,
     *     net_worth: string,
     * }
     */
    public function calculateAsOf(User $owner, ?CarbonInterface $asOfDate = null): array
    {
        $dateString = ($asOfDate ?? now()->utc())->toDateString();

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

        $trackedAssetsTotal = MoneyDecimal::zero();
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
                ->value('value');

            $assetValue = $latestValuation !== null
                ? MoneyDecimal::of((string) $latestValuation)
                : MoneyDecimal::of((string) $asset->acquisition_cost);

            $trackedAssetsTotal = $trackedAssetsTotal->plus($assetValue);
        }

        $totalLiabilities = MoneyDecimal::zero();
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
                ->value('outstanding_amount');

            $outstanding = $latestSnapshot !== null
                ? MoneyDecimal::of((string) $latestSnapshot)
                : MoneyDecimal::of((string) $liability->original_amount);

            $totalLiabilities = $totalLiabilities->plus($outstanding);
        }

        $totalAssets = $liquidTotal->plus($trackedAssetsTotal);
        $netWorth = $totalAssets->minus($totalLiabilities);

        return [
            'as_of_date' => $dateString,
            'currency_code' => (string) config('accountant.base_currency', 'IDR'),
            'liquid_accounts' => $liquidTotal->toDatabaseString(),
            'tracked_assets' => $trackedAssetsTotal->toDatabaseString(),
            'total_assets' => $totalAssets->toDatabaseString(),
            'total_liabilities' => $totalLiabilities->toDatabaseString(),
            'net_worth' => $netWorth->toDatabaseString(),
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

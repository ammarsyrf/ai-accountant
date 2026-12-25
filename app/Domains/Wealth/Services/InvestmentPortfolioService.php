<?php

declare(strict_types=1);

namespace App\Domains\Wealth\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Exact-decimal investment holdings ledger (stocks, mutual funds, bonds, gold).
 * Uses bcmath exclusively, never invents market prices, and preserves original currency.
 */
final class InvestmentPortfolioService
{
    /**
     * @param  array{
     *     symbol: string,
     *     name?: ?string,
     *     asset_class?: string,
     *     platform?: ?string,
     *     currency_code?: string,
     *     transaction_type: string,
     *     transaction_date: string,
     *     units?: string|int,
     *     unit_price?: string|int,
     *     gross_amount?: string|int|null,
     *     fee_amount?: string|int|null,
     *     source_reference?: ?string,
     *     notes?: ?string,
     * }  $data
     * @return array<string, mixed>
     */
    public function recordTransaction(User $owner, array $data): array
    {
        $symbol = strtoupper(trim($data['symbol']));
        $currency = strtoupper(trim((string) ($data['currency_code'] ?? config('accountant.base_currency', 'IDR'))));
        $type = strtolower(trim($data['transaction_type']));

        if (! in_array($type, ['buy', 'sell', 'dividend'], true)) {
            throw new InvalidArgumentException("Unsupported investment transaction type: {$type}");
        }

        $units = bcadd((string) ($data['units'] ?? '0'), '0', 6);
        $unitPrice = bcadd((string) ($data['unit_price'] ?? '0'), '0', 6);
        $fee = bcadd((string) ($data['fee_amount'] ?? '0'), '0', 2);

        if (bccomp($fee, '0', 2) < 0) {
            throw new InvalidArgumentException('Brokerage fee cannot be negative.');
        }

        $gross = isset($data['gross_amount']) && $data['gross_amount'] !== null && $data['gross_amount'] !== ''
            ? bcadd((string) $data['gross_amount'], '0', 2)
            : bcadd(bcmul($units, $unitPrice, 6), '0', 2);

        if (bccomp($gross, '0', 2) <= 0) {
            throw new InvalidArgumentException('Transaction amount must be positive.');
        }

        return DB::transaction(function () use ($owner, $symbol, $currency, $type, $data, $units, $unitPrice, $fee, $gross): array {
            $holding = DB::table('investment_holdings')
                ->where('user_id', $owner->id)
                ->where('symbol', $symbol)
                ->where('currency_code', $currency)
                ->lockForUpdate()
                ->first();

            if ($holding === null) {
                $id = DB::table('investment_holdings')->insertGetId([
                    'user_id' => $owner->id,
                    'symbol' => $symbol,
                    'name' => mb_substr(trim((string) ($data['name'] ?? $symbol)), 0, 160),
                    'asset_class' => strtolower(trim((string) ($data['asset_class'] ?? 'stock'))),
                    'platform' => isset($data['platform']) ? mb_substr(trim((string) $data['platform']), 0, 80) : null,
                    'currency_code' => $currency,
                    'units' => '0.000000',
                    'avg_cost' => '0.000000',
                    'realized_gain_loss' => '0.00',
                    'total_dividends' => '0.00',
                    'total_fees' => '0.00',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $holding = DB::table('investment_holdings')->where('id', $id)->first();
            }

            $oldUnits = (string) $holding->units;
            $oldAvg = (string) $holding->avg_cost;
            $oldRealized = (string) $holding->realized_gain_loss;
            $oldDivs = (string) $holding->total_dividends;
            $oldFees = (string) $holding->total_fees;

            $newUnits = $oldUnits;
            $newAvg = $oldAvg;
            $txRealized = '0.00';
            $newRealized = $oldRealized;
            $newDivs = $oldDivs;
            $newFees = bcadd($oldFees, $fee, 2);

            if ($type === 'buy') {
                if (bccomp($units, '0', 6) <= 0) {
                    throw new InvalidArgumentException('Buy units must be greater than zero.');
                }
                $oldCostBasis = bcmul($oldUnits, $oldAvg, 6);
                $buyCostBasis = bcadd($gross, $fee, 6);
                $newUnits = bcadd($oldUnits, $units, 6);
                $newAvg = bcdiv(bcadd($oldCostBasis, $buyCostBasis, 6), $newUnits, 6);
            } elseif ($type === 'sell') {
                if (bccomp($units, '0', 6) <= 0 || bccomp($units, $oldUnits, 6) > 0) {
                    throw new InvalidArgumentException('Sell units must be positive and not exceed held units.');
                }
                $soldCostBasis = bcmul($units, $oldAvg, 6);
                $proceeds = bcsub($gross, $fee, 6);
                $txRealized = bcadd(bcsub($proceeds, $soldCostBasis, 6), '0', 2);
                $newUnits = bcsub($oldUnits, $units, 6);
                $newRealized = bcadd($oldRealized, $txRealized, 2);
                if (bccomp($newUnits, '0', 6) === 0) {
                    $newAvg = '0.000000';
                }
            } else {
                // Dividend / distribution
                $netDividend = bcsub($gross, $fee, 2);
                $newDivs = bcadd($oldDivs, $netDividend, 2);
            }

            DB::table('investment_transactions')->insert([
                'user_id' => $owner->id,
                'holding_id' => $holding->id,
                'transaction_type' => $type,
                'transaction_date' => $data['transaction_date'],
                'units' => $units,
                'unit_price' => $unitPrice,
                'gross_amount' => $gross,
                'fee_amount' => $fee,
                'realized_gain_loss' => $txRealized,
                'currency_code' => $currency,
                'source_reference' => $data['source_reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('investment_holdings')->where('id', $holding->id)->update([
                'units' => $newUnits,
                'avg_cost' => $newAvg,
                'realized_gain_loss' => $newRealized,
                'total_dividends' => $newDivs,
                'total_fees' => $newFees,
                'updated_at' => now(),
            ]);

            return (array) DB::table('investment_holdings')->where('id', $holding->id)->first();
        });
    }

    public function updatePrice(
        User $owner,
        int $holdingId,
        string $price,
        string $priceDate,
        string $priceSource = 'manual',
    ): void {
        if (! in_array($priceSource, ['manual', 'imported'], true)) {
            throw new InvalidArgumentException('price_source must be manual or imported.');
        }
        if (bccomp($price, '0', 6) < 0) {
            throw new InvalidArgumentException('Price cannot be negative.');
        }

        $updated = DB::table('investment_holdings')
            ->where('id', $holdingId)
            ->where('user_id', $owner->id)
            ->update([
                'latest_price' => bcadd($price, '0', 6),
                'latest_price_date' => $priceDate,
                'price_source' => $priceSource,
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            throw new InvalidArgumentException('Investment holding not found for owner.');
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function portfolioForOwner(User $owner): array
    {
        $rows = DB::table('investment_holdings')
            ->where('user_id', $owner->id)
            ->orderBy('symbol')
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $costBasis = bcadd(bcmul((string) $row->units, (string) $row->avg_cost, 6), '0', 2);
            $marketValue = null;
            $unrealized = null;
            $totalReturn = null;

            if ($row->latest_price !== null) {
                $marketValue = bcadd(bcmul((string) $row->units, (string) $row->latest_price, 6), '0', 2);
                $unrealized = bcsub($marketValue, $costBasis, 2);
                $totalReturn = bcadd(
                    bcadd((string) $row->realized_gain_loss, $unrealized, 2),
                    (string) $row->total_dividends,
                    2,
                );
            }

            $out[] = [
                'id' => (int) $row->id,
                'symbol' => (string) $row->symbol,
                'name' => (string) $row->name,
                'asset_class' => (string) $row->asset_class,
                'platform' => $row->platform !== null ? (string) $row->platform : null,
                'currency_code' => (string) $row->currency_code,
                'units' => (string) $row->units,
                'avg_cost' => (string) $row->avg_cost,
                'cost_basis' => $costBasis,
                'latest_price' => $row->latest_price !== null ? (string) $row->latest_price : null,
                'latest_price_date' => $row->latest_price_date !== null ? (string) $row->latest_price_date : null,
                'price_source' => $row->price_source !== null ? (string) $row->price_source : null,
                'market_value' => $marketValue,
                'unrealized_gain_loss' => $unrealized,
                'realized_gain_loss' => (string) $row->realized_gain_loss,
                'total_dividends' => (string) $row->total_dividends,
                'total_fees' => (string) $row->total_fees,
                'total_return' => $totalReturn,
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function transactionHistoryForOwner(User $owner, int $limit = 50): array
    {
        $rows = DB::table('investment_transactions')
            ->join('investment_holdings', 'investment_holdings.id', '=', 'investment_transactions.holding_id')
            ->where('investment_transactions.user_id', $owner->id)
            ->orderByDesc('investment_transactions.transaction_date')
            ->orderByDesc('investment_transactions.id')
            ->limit($limit)
            ->get([
                'investment_transactions.id',
                'investment_transactions.holding_id',
                'investment_holdings.symbol',
                'investment_transactions.transaction_type',
                'investment_transactions.transaction_date',
                'investment_transactions.units',
                'investment_transactions.unit_price',
                'investment_transactions.gross_amount',
                'investment_transactions.fee_amount',
                'investment_transactions.realized_gain_loss',
                'investment_transactions.currency_code',
                'investment_transactions.source_reference',
                'investment_transactions.notes',
            ]);

        return $rows->map(static fn (object $r): array => [
            'id' => (int) $r->id,
            'holding_id' => (int) $r->holding_id,
            'symbol' => (string) $r->symbol,
            'transaction_type' => (string) $r->transaction_type,
            'transaction_date' => (string) $r->transaction_date,
            'units' => (string) $r->units,
            'unit_price' => (string) $r->unit_price,
            'gross_amount' => (string) $r->gross_amount,
            'fee_amount' => (string) $r->fee_amount,
            'realized_gain_loss' => (string) $r->realized_gain_loss,
            'currency_code' => (string) $r->currency_code,
            'source_reference' => $r->source_reference !== null ? (string) $r->source_reference : null,
            'notes' => $r->notes !== null ? (string) $r->notes : null,
        ])->values()->all();
    }
}

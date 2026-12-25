<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Services;

use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Historical FX rate lookup & conversion reusing the existing fx_rates table.
 * Uses exact decimal arithmetic (never float) and NEVER invents missing rates.
 */
final class FxRateService
{
    public function resolveBaseCurrency(?User $owner = null): string
    {
        $prefs = $owner !== null && is_array($owner->preferences) ? $owner->preferences : [];
        $preferred = is_string($prefs['base_currency'] ?? null) ? strtoupper(trim($prefs['base_currency'])) : '';
        if (strlen($preferred) === 3) {
            return $preferred;
        }

        return strtoupper(trim((string) config('accountant.base_currency', 'IDR')));
    }

    public function recordRate(
        string $baseCurrency,
        string $quoteCurrency,
        string $rate,
        string $rateDate,
        string $source = 'manual',
    ): void {
        $base = strtoupper(trim($baseCurrency));
        $quote = strtoupper(trim($quoteCurrency));

        if (strlen($base) !== 3 || strlen($quote) !== 3) {
            throw new InvalidArgumentException('Currency codes must be 3-letter ISO 4217 codes.');
        }
        if (bccomp($rate, '0', 6) <= 0) {
            throw new InvalidArgumentException('Exchange rate must be greater than zero.');
        }

        DB::table('fx_rates')->updateOrInsert(
            [
                'base_currency' => $base,
                'quote_currency' => $quote,
                'rate_date' => $rateDate,
            ],
            [
                'rate' => bcadd($rate, '0', 6),
                'source' => $source,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    /**
     * Convert an exact decimal amount using the latest historical rate on or before $asOfDate.
     * Returns null when no rate is stored — never fabricates exchange rates.
     *
     * @return array{original_amount: string, original_currency: string, converted_amount: string, target_currency: string, rate: string, rate_date: string, source: string}|null
     */
    public function convert(
        string $amount,
        string $fromCurrency,
        string $toCurrency,
        string $asOfDate,
    ): ?array {
        $from = strtoupper(trim($fromCurrency));
        $to = strtoupper(trim($toCurrency));
        $exactAmount = MoneyDecimal::of($amount)->toDatabaseString();

        if ($from === $to) {
            return [
                'original_amount' => $exactAmount,
                'original_currency' => $from,
                'converted_amount' => $exactAmount,
                'target_currency' => $to,
                'rate' => '1.000000',
                'rate_date' => $asOfDate,
                'source' => 'identity',
            ];
        }

        $row = DB::table('fx_rates')
            ->where('base_currency', $from)
            ->where('quote_currency', $to)
            ->where('rate_date', '<=', $asOfDate)
            ->orderByDesc('rate_date')
            ->first();

        if ($row === null) {
            return null;
        }

        $converted = bcadd(bcmul($exactAmount, (string) $row->rate, 6), '0', 2);

        return [
            'original_amount' => $exactAmount,
            'original_currency' => $from,
            'converted_amount' => $converted,
            'target_currency' => $to,
            'rate' => (string) $row->rate,
            'rate_date' => (string) $row->rate_date,
            'source' => (string) $row->source,
        ];
    }

    /**
     * Aggregate multi-currency items into a base currency total using exact historical rates.
     * Never mixes currencies when a rate is missing and never treats unavailable rates as zero.
     *
     * @param  list<array{amount: string, currency_code: string, date: string}>  $items
     * @return array{
     *     base_currency: string,
     *     converted_total: string,
     *     converted_count: int,
     *     missing_count: int,
     *     is_complete: bool,
     *     unconverted_by_currency: array<string, string>,
     * }
     */
    public function aggregateToBase(array $items, string $baseCurrency): array
    {
        $base = strtoupper(trim($baseCurrency));
        $total = '0.00';
        $convertedCount = 0;
        $missingCount = 0;
        $unconverted = [];

        foreach ($items as $item) {
            $currency = strtoupper(trim($item['currency_code']));
            $amount = MoneyDecimal::of($item['amount'])->toDatabaseString();
            $conversion = $this->convert($amount, $currency, $base, $item['date']);

            if ($conversion === null) {
                $missingCount++;
                $unconverted[$currency] = bcadd($unconverted[$currency] ?? '0.00', $amount, 2);

                continue;
            }

            $total = bcadd($total, $conversion['converted_amount'], 2);
            $convertedCount++;
        }

        return [
            'base_currency' => $base,
            'converted_total' => $total,
            'converted_count' => $convertedCount,
            'missing_count' => $missingCount,
            'is_complete' => $missingCount === 0,
            'unconverted_by_currency' => $unconverted,
        ];
    }

    /**
     * Merge unconverted currency buckets from multiple aggregateToBase() results.
     *
     * @param  list<array{missing_count: int, unconverted_by_currency: array<string, string>}>  $summaries
     * @return array{missing_count: int, is_complete: bool, unconverted_by_currency: array<string, string>}
     */
    public function mergeMissing(array $summaries): array
    {
        $missingCount = 0;
        $unconverted = [];

        foreach ($summaries as $summary) {
            $missingCount += $summary['missing_count'];
            foreach ($summary['unconverted_by_currency'] as $currency => $amount) {
                $unconverted[$currency] = bcadd($unconverted[$currency] ?? '0.00', $amount, 2);
            }
        }

        return [
            'missing_count' => $missingCount,
            'is_complete' => $missingCount === 0,
            'unconverted_by_currency' => $unconverted,
        ];
    }
}

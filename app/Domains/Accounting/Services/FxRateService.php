<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Services;

use App\Support\Money\MoneyDecimal;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Historical FX rate lookup & conversion reusing the existing fx_rates table.
 * Uses exact decimal arithmetic (never float) and NEVER invents missing rates.
 */
final class FxRateService
{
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
}

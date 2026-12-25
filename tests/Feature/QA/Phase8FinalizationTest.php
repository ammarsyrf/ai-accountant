<?php

declare(strict_types=1);

use App\Domains\Accounting\Services\FxRateService;

it('aggregates multi-currency items into base currency with exact historical rates and separates missing currencies', function (): void {
    $fx = app(FxRateService::class);
    $fx->recordRate('USD', 'IDR', '16000.000000', '2026-12-10', 'manual');

    $summary = $fx->aggregateToBase([
        ['amount' => '100000.00', 'currency_code' => 'IDR', 'date' => '2026-12-15'],
        ['amount' => '10.00', 'currency_code' => 'USD', 'date' => '2026-12-15'],
        ['amount' => '5.00', 'currency_code' => 'EUR', 'date' => '2026-12-15'],
        ['amount' => '15.00', 'currency_code' => 'EUR', 'date' => '2026-12-16'],
    ], 'IDR');

    // IDR 100,000 + USD 10 * 16,000 = 260,000; EUR 20 remains separated as unconverted (never treated as 0).
    expect($summary['base_currency'])->toBe('IDR')
        ->and($summary['converted_total'])->toBe('260000.00')
        ->and($summary['converted_count'])->toBe(2)
        ->and($summary['missing_count'])->toBe(2)
        ->and($summary['is_complete'])->toBeFalse()
        ->and($summary['unconverted_by_currency'])->toBe(['EUR' => '20.00']);

    // Complete aggregation when all items share base currency (no double conversion).
    $complete = $fx->aggregateToBase([
        ['amount' => '50000.00', 'currency_code' => 'IDR', 'date' => '2026-12-15'],
        ['amount' => '25000.00', 'currency_code' => 'IDR', 'date' => '2026-12-15'],
    ], 'IDR');
    expect($complete['is_complete'])->toBeTrue()
        ->and($complete['converted_total'])->toBe('75000.00')
        ->and($complete['unconverted_by_currency'])->toBe([]);
});

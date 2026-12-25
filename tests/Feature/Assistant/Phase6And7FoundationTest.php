<?php

declare(strict_types=1);

use App\Domains\Accounting\Services\FxRateService;

it('converts historical FX amounts using exact decimal arithmetic and never invents missing rates', function (): void {
    $fx = app(FxRateService::class);
    $fx->recordRate('USD', 'IDR', '16250.500000', '2026-12-20', 'manual');

    $converted = $fx->convert('10.00', 'USD', 'IDR', '2026-12-25');
    expect($converted)->not->toBeNull()
        ->and($converted['original_amount'])->toBe('10.00')
        ->and($converted['converted_amount'])->toBe('162505.00')
        ->and($converted['rate'])->toBe('16250.500000')
        ->and($converted['rate_date'])->toBe('2026-12-20');

    // Identity conversion
    $same = $fx->convert('150000.00', 'IDR', 'IDR', '2026-12-25');
    expect($same['converted_amount'])->toBe('150000.00')
        ->and($same['source'])->toBe('identity');

    // Missing pair/date -> returns null, never fabricates a rate
    expect($fx->convert('10.00', 'EUR', 'IDR', '2026-12-25'))->toBeNull();
});

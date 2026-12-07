<?php

declare(strict_types=1);

use App\Support\Money\MoneyDecimal;

it('preserves exact decimal arithmetic without floating point drift', function (): void {
    $a = MoneyDecimal::of('0.10');
    $b = MoneyDecimal::of('0.20');

    expect($a->plus($b)->toDatabaseString())->toBe('0.30')
        ->and($a->plus($b)->equals(MoneyDecimal::of('0.30')))->toBeTrue();
});

it('handles large IDR amounts and subtraction accurately', function (): void {
    $balance = MoneyDecimal::of('1500000000.50');
    $expense = MoneyDecimal::of('350000.25');

    expect($balance->minus($expense)->toDatabaseString())->toBe('1499650000.25')
        ->and(MoneyDecimal::of('1250000.00')->formatIdr())->toBe('Rp 1.250.000,00')
        ->and(MoneyDecimal::of('-50000')->formatIdr())->toBe('-Rp 50.000,00');
});

it('rejects empty or non-numeric monetary strings', function (string $invalid): void {
    expect(fn () => MoneyDecimal::of($invalid))->toThrow(InvalidArgumentException::class);
})->with(['', '   ', 'Rp 10.000', 'abc']);

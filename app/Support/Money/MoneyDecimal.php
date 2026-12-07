<?php

declare(strict_types=1);

namespace App\Support\Money;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

final class MoneyDecimal
{
    public const SCALE = 2;

    private function __construct(
        private readonly BigDecimal $amount,
    ) {}

    public static function of(string|int $value): self
    {
        if (is_string($value) && trim($value) === '') {
            throw new InvalidArgumentException('Monetary amount cannot be empty.');
        }

        try {
            $decimal = BigDecimal::of(is_string($value) ? trim($value) : $value)
                ->toScale(self::SCALE, RoundingMode::HalfUp);
        } catch (MathException $e) {
            throw new InvalidArgumentException('Invalid decimal monetary amount.', 0, $e);
        }

        return new self($decimal);
    }

    public static function zero(): self
    {
        return new self(BigDecimal::zero()->toScale(self::SCALE));
    }

    public function plus(self $other): self
    {
        return new self($this->amount->plus($other->amount)->toScale(self::SCALE, RoundingMode::HalfUp));
    }

    public function minus(self $other): self
    {
        return new self($this->amount->minus($other->amount)->toScale(self::SCALE, RoundingMode::HalfUp));
    }

    public function isPositive(): bool
    {
        return $this->amount->isPositive();
    }

    public function isNegative(): bool
    {
        return $this->amount->isNegative();
    }

    public function isZero(): bool
    {
        return $this->amount->isZero();
    }

    public function compareTo(self $other): int
    {
        return $this->amount->compareTo($other->amount);
    }

    public function equals(self $other): bool
    {
        return $this->amount->isEqualTo($other->amount);
    }

    public function toDatabaseString(): string
    {
        return (string) $this->amount;
    }

    public function formatIdr(): string
    {
        $negative = $this->amount->isNegative();
        $abs = (string) $this->amount->abs();
        [$whole, $fraction] = explode('.', $abs);
        $grouped = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole) ?? $whole;
        $prefix = $negative ? '-Rp ' : 'Rp ';

        return "{$prefix}{$grouped},{$fraction}";
    }
}

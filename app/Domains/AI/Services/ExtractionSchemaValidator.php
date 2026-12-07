<?php

declare(strict_types=1);

namespace App\Domains\AI\Services;

use App\Support\Money\MoneyDecimal;
use InvalidArgumentException;

final class ExtractionSchemaValidator
{
    private const ALLOWED_TYPES = [
        'income',
        'expense',
        'transfer',
        'refund',
        'fee',
        'adjustment',
        'asset_purchase',
        'liability_payment',
        'investment',
    ];

    private const ALLOWED_PAYMENT_STATUSES = [
        'paid',
        'unpaid',
        'pending',
        'refunded',
        'unknown',
    ];

    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: list<string>, normalized: array<string, mixed>}
     */
    public function validate(array $payload): array
    {
        $errors = [];

        $type = $payload['transaction_type'] ?? null;
        if (! is_string($type) || ! in_array($type, self::ALLOWED_TYPES, true)) {
            $errors[] = 'Invalid or missing transaction_type.';
        }

        $amountNormalized = null;
        $rawAmount = $payload['amount'] ?? null;
        if (! is_string($rawAmount) && ! is_int($rawAmount)) {
            $errors[] = 'Amount must be a positive decimal string.';
        } else {
            try {
                $decimal = MoneyDecimal::of($rawAmount);
                if (! $decimal->isPositive()) {
                    $errors[] = 'Amount must be greater than zero.';
                } else {
                    $amountNormalized = $decimal->toDatabaseString();
                }
            } catch (InvalidArgumentException) {
                $errors[] = 'Amount is not a valid decimal string.';
            }
        }

        $currency = $payload['currency'] ?? null;
        /** @var list<string> $supportedCurrencies */
        $supportedCurrencies = config('ai.supported_currencies', ['IDR', 'USD']);
        if (! is_string($currency) || ! in_array(strtoupper($currency), $supportedCurrencies, true)) {
            $errors[] = 'Unsupported or missing currency.';
        } else {
            $currency = strtoupper($currency);
        }

        $date = $payload['transaction_date'] ?? null;
        if ($date !== null) {
            if (! is_string($date) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                $errors[] = 'transaction_date must be a valid YYYY-MM-DD date or null.';
            }
        }

        $paymentStatus = $payload['payment_status'] ?? null;
        if ($paymentStatus !== null && (! is_string($paymentStatus) || ! in_array($paymentStatus, self::ALLOWED_PAYMENT_STATUSES, true))) {
            $errors[] = 'Invalid payment_status.';
        }

        $taxNormalized = $this->validateOptionalNonNegativeDecimal($payload['tax_amount'] ?? null, 'tax_amount', $errors);
        $feeNormalized = $this->validateOptionalNonNegativeDecimal($payload['fee_amount'] ?? null, 'fee_amount', $errors);

        $confidence = $payload['confidence'] ?? null;
        $confidenceNormalized = null;
        if ($confidence !== null) {
            if (! is_numeric($confidence) || bccomp((string) $confidence, '0', 4) < 0 || bccomp((string) $confidence, '1', 4) > 0) {
                $errors[] = 'confidence must be between 0 and 1.';
            } else {
                $confidenceNormalized = bcadd((string) $confidence, '0', 4);
            }
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'normalized' => [
                'transaction_type' => is_string($type) ? $type : 'expense',
                'merchant' => isset($payload['merchant']) && is_string($payload['merchant']) ? mb_substr($payload['merchant'], 0, 255) : null,
                'transaction_date' => is_string($date) ? $date : null,
                'amount' => $amountNormalized,
                'currency' => is_string($currency) ? $currency : 'IDR',
                'description' => isset($payload['description']) && is_string($payload['description']) ? mb_substr($payload['description'], 0, 500) : null,
                'payment_status' => is_string($paymentStatus) ? $paymentStatus : null,
                'payment_method' => isset($payload['payment_method']) && is_string($payload['payment_method']) ? mb_substr($payload['payment_method'], 0, 64) : null,
                'reference' => isset($payload['reference']) && is_string($payload['reference']) ? mb_substr($payload['reference'], 0, 255) : null,
                'tax_amount' => $taxNormalized,
                'fee_amount' => $feeNormalized,
                'suggested_category' => isset($payload['suggested_category']) && is_string($payload['suggested_category']) ? mb_substr($payload['suggested_category'], 0, 128) : null,
                'confidence' => $confidenceNormalized,
            ],
        ];
    }

    /**
     * @param  list<string>  $errors
     */
    private function validateOptionalNonNegativeDecimal(mixed $value, string $field, array &$errors): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value) && ! is_int($value)) {
            $errors[] = "{$field} must be a decimal string or null.";

            return null;
        }

        try {
            $decimal = MoneyDecimal::of($value);
            if ($decimal->isNegative()) {
                $errors[] = "{$field} cannot be negative.";

                return null;
            }

            return $decimal->toDatabaseString();
        } catch (InvalidArgumentException) {
            $errors[] = "{$field} is not a valid decimal string.";

            return null;
        }
    }
}

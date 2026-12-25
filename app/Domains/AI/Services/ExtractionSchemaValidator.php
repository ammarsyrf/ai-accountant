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
     * Validate either a legacy single-transaction payload or a multi-transaction
     * {"transactions": [...]} envelope.
     *
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: list<string>, items: list<array{normalized: array<string, mixed>, raw: array<string, mixed>, errors: list<string>}>}
     */
    public function validateMany(array $payload): array
    {
        if (array_key_exists('transactions', $payload)) {
            if (! is_array($payload['transactions'])) {
                return [
                    'valid' => false,
                    'errors' => ['transactions must be an array.'],
                    'items' => [],
                ];
            }

            $items = [];
            $errors = [];

            foreach ($payload['transactions'] as $index => $row) {
                if (! is_array($row)) {
                    $errors[] = "transactions[{$index}] must be an object.";

                    continue;
                }

                $result = $this->validate($row);
                $items[] = [
                    'normalized' => $result['normalized'],
                    'raw' => $row,
                    'errors' => $result['errors'],
                ];

                foreach ($result['errors'] as $err) {
                    $errors[] = "transactions[{$index}]: {$err}";
                }
            }

            $hasValidItem = false;
            foreach ($items as $item) {
                if ($item['errors'] === [] && $item['normalized']['amount'] !== null) {
                    $hasValidItem = true;
                    break;
                }
            }

            // 0 transactions with no errors is valid (e.g. non-transactional summary page).
            $overallValid = $items === [] ? $errors === [] : $hasValidItem;

            return [
                'valid' => $overallValid,
                'errors' => $errors,
                'items' => $items,
            ];
        }

        $single = $this->validate($payload);

        return [
            'valid' => $single['valid'],
            'errors' => $single['errors'],
            'items' => [[
                'normalized' => $single['normalized'],
                'raw' => $payload,
                'errors' => $single['errors'],
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: list<string>, normalized: array<string, mixed>}
     */
    public function validate(array $payload): array
    {
        $errors = [];

        $direction = isset($payload['direction']) && is_string($payload['direction'])
            ? strtolower(trim($payload['direction']))
            : null;

        $type = $payload['transaction_type'] ?? null;
        if (($type === null || $type === '') && in_array($direction, ['debit', 'credit'], true)) {
            $type = $direction === 'credit' ? 'income' : 'expense';
        }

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

        $currencyRaw = $payload['currency'] ?? null;
        $trimmedRawCurrency = is_string($currencyRaw) ? strtoupper(trim($currencyRaw)) : '';
        /** @var list<string> $ambiguousSymbols */
        $ambiguousSymbols = config('ai.ambiguous_currency_symbols', ['¥', '$']);
        $isAmbiguousCurrency = $trimmedRawCurrency !== '' && in_array($trimmedRawCurrency, $ambiguousSymbols, true);
        $currency = $this->normalizeCurrency($currencyRaw);
        /** @var list<string> $supportedCurrencies */
        $supportedCurrencies = config('ai.supported_currencies', ['IDR', 'USD']);
        if ($currency === null || ! in_array($currency, $supportedCurrencies, true)) {
            $label = is_scalar($currencyRaw) ? (string) $currencyRaw : 'null';
            $errors[] = "Unsupported or missing currency '{$label}'.";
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
        $balanceAfter = $this->validateOptionalNonNegativeDecimal($payload['balance_after'] ?? null, 'balance_after', $errors);

        $confidence = $payload['confidence'] ?? null;
        $confidenceNormalized = null;
        if ($confidence !== null) {
            if (! is_numeric($confidence) || bccomp((string) $confidence, '0', 4) < 0 || bccomp((string) $confidence, '1', 4) > 0) {
                $errors[] = 'confidence must be between 0 and 1.';
            } else {
                $confidenceNormalized = bcadd((string) $confidence, '0', 4);
            }
        }

        $reference = $payload['reference'] ?? $payload['reference_number'] ?? null;
        $suggestedCategory = $payload['suggested_category'] ?? $payload['category'] ?? null;

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'normalized' => [
                'transaction_type' => is_string($type) ? $type : 'expense',
                'direction' => in_array($direction, ['debit', 'credit'], true) ? $direction : null,
                'merchant' => isset($payload['merchant']) && is_string($payload['merchant']) ? mb_substr($payload['merchant'], 0, 255) : null,
                'transaction_date' => is_string($date) ? $date : null,
                'amount' => $amountNormalized,
                'currency' => $currency ?? '',
                'currency_ambiguous' => $isAmbiguousCurrency,
                'raw_currency' => $trimmedRawCurrency !== '' ? $trimmedRawCurrency : null,
                'description' => isset($payload['description']) && is_string($payload['description']) ? mb_substr($payload['description'], 0, 500) : null,
                'payment_status' => is_string($paymentStatus) ? $paymentStatus : null,
                'payment_method' => isset($payload['payment_method']) && is_string($payload['payment_method']) ? mb_substr($payload['payment_method'], 0, 64) : null,
                'reference' => is_string($reference) && trim($reference) !== '' ? mb_substr(trim($reference), 0, 255) : null,
                'tax_amount' => $taxNormalized,
                'fee_amount' => $feeNormalized,
                'balance_after' => $balanceAfter,
                'suggested_category' => is_string($suggestedCategory) && trim($suggestedCategory) !== '' ? mb_substr(trim($suggestedCategory), 0, 128) : null,
                'confidence' => $confidenceNormalized,
            ],
        ];
    }

    public function normalizeCurrency(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        $trimmed = strtoupper(trim($raw));
        if ($trimmed === '') {
            return null;
        }

        /** @var array<string, string> $aliases */
        $aliases = config('ai.currency_aliases', [
            'RP' => 'IDR',
            'RP.' => 'IDR',
            'US$' => 'USD',
            '$' => 'USD',
            'S$' => 'SGD',
            '€' => 'EUR',
            '£' => 'GBP',
            '¥' => 'JPY',
            'JP¥' => 'JPY',
            'CN¥' => 'CNY',
            'RMB' => 'CNY',
            'RM' => 'MYR',
            'A$' => 'AUD',
            '฿' => 'THB',
            'HK$' => 'HKD',
            'C$' => 'CAD',
            'SFR' => 'CHF',
            'SFR.' => 'CHF',
            '₩' => 'KRW',
        ]);

        return $aliases[$trimmed] ?? $trimmed;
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

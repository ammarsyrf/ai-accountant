<?php

declare(strict_types=1);

namespace App\Domains\Assistant\Services;

use App\Domains\Transactions\Enums\TransactionType;

final class ExpenseCommand
{
    /** @return array{type: TransactionType, description: string, amount: string, account_hint: ?string}|null */
    public function parse(string $text): ?array
    {
        $pattern = '/^(?:catat\s+)?(beli|jajan|bayar|terima|dapet|dapat|masuk)\s+([^\d\n]{1,100}?)\s+(?:rp\.?\s*)?(\d{1,3}(?:\.\d{3})+|\d{1,9})\s*(k|rb|ribu|jt|juta)?(?:\s+(?:pakai|pake|dari|via|ke)\s+([a-z0-9 \-]{2,40}))?\s*$/iu';
        if (preg_match($pattern, trim($text), $matches) !== 1) {
            return null;
        }

        $verb = mb_strtolower($matches[1]);
        $type = in_array($verb, ['terima', 'dapet', 'dapat', 'masuk'], true)
            ? TransactionType::Income
            : TransactionType::Expense;

        $description = trim($matches[2]);
        $number = (int) str_replace('.', '', $matches[3]);
        $unit = mb_strtolower((string) ($matches[4] ?? ''));
        $multiplier = match ($unit) {
            'k', 'rb', 'ribu' => 1000,
            'jt', 'juta' => 1000000,
            default => 1,
        };
        $amount = $number * $multiplier;

        if ($description === '' || $amount <= 0 || $amount > 100000000000 || preg_match('/\b(?:dan|atau|kemarin|besok|tanggal)\b/iu', $description)) {
            return null;
        }

        $accountHint = isset($matches[5]) && trim($matches[5]) !== '' ? trim($matches[5]) : null;

        return [
            'type' => $type,
            'description' => $description,
            'amount' => (string) $amount,
            'account_hint' => $accountHint,
        ];
    }
}

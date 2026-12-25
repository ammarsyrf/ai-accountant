<?php

declare(strict_types=1);

namespace App\Domains\Assistant\Services;

final class ExpenseCommand
{
    /** @return array{description: string, amount: string}|null */
    public function parse(string $text): ?array
    {
        $pattern = '/^(?:catat\s+)?(?:beli|jajan|bayar)\s+([^\d\n]{1,100}?)\s+(?:rp\.?\s*)?(\d{1,3}(?:\.\d{3})+|\d{1,9})\s*(k|rb|ribu)?\s*$/iu';
        if (preg_match($pattern, trim($text), $matches) !== 1) {
            return null;
        }

        $description = trim($matches[1]);
        $number = (int) str_replace('.', '', $matches[2]);
        $amount = $number * (isset($matches[3]) && $matches[3] !== '' ? 1000 : 1);
        if ($description === '' || $amount <= 0 || $amount > 1000000000 || preg_match('/\b(?:dan|atau|kemarin|besok|tanggal)\b/iu', $description)) {
            return null;
        }

        return ['description' => $description, 'amount' => (string) $amount];
    }
}

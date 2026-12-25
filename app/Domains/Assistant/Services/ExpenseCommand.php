<?php

declare(strict_types=1);

namespace App\Domains\Assistant\Services;

use App\Domains\Transactions\Enums\TransactionType;

final class ExpenseCommand
{
    public function parseUndo(string $text): bool
    {
        return preg_match('/^(?:batal|batalkan|undo|hapus\s+terakhir|batalkan\s+terakhir)\s*$/iu', trim($text)) === 1;
    }

    /** @return array{amount: string, from_hint: string, to_hint: string, date_offset: int}|null */
    public function parseTransfer(string $text): ?array
    {
        $trimmed = trim($text);
        $dateOffset = 0;
        if (preg_match('/\s+kemarin\s*$/iu', $trimmed) === 1) {
            $dateOffset = -1;
            $trimmed = trim((string) preg_replace('/\s+kemarin\s*$/iu', '', $trimmed));
        }

        // Pattern A: "top up gopay 100k dari bca"
        if (preg_match('/^(?:catat\s+)?top\s*up\s+([a-z0-9 \-]{2,40}?)\s+(?:rp\.?\s*)?(\d{1,3}(?:\.\d{3})+|\d{1,9})\s*(k|rb|ribu|jt|juta)?\s+dari\s+([a-z0-9 \-]{2,40})\s*$/iu', $trimmed, $m) === 1) {
            $amount = $this->normalizeAmount($m[2], (string) ($m[3] ?? ''));
            if ($amount !== null) {
                return [
                    'amount' => $amount,
                    'to_hint' => trim($m[1]),
                    'from_hint' => trim($m[4]),
                    'date_offset' => $dateOffset,
                ];
            }
        }

        // Pattern B: "pindah 50k dari bca ke jago"
        if (preg_match('/^(?:catat\s+)?(?:pindah|transfer)\s+(?:rp\.?\s*)?(\d{1,3}(?:\.\d{3})+|\d{1,9})\s*(k|rb|ribu|jt|juta)?\s+dari\s+([a-z0-9 \-]{2,40}?)\s+ke\s+([a-z0-9 \-]{2,40})\s*$/iu', $trimmed, $m) === 1) {
            $amount = $this->normalizeAmount($m[1], (string) ($m[2] ?? ''));
            if ($amount !== null) {
                return [
                    'amount' => $amount,
                    'from_hint' => trim($m[3]),
                    'to_hint' => trim($m[4]),
                    'date_offset' => $dateOffset,
                ];
            }
        }

        return null;
    }

    /** @return array{type: TransactionType, description: string, amount: string, account_hint: ?string, date_offset: int}|null */
    public function parse(string $text): ?array
    {
        $trimmed = trim($text);
        $dateOffset = 0;
        if (preg_match('/\s+kemarin\s*$/iu', $trimmed) === 1) {
            $dateOffset = -1;
            $trimmed = trim((string) preg_replace('/\s+kemarin\s*$/iu', '', $trimmed));
        }

        $pattern = '/^(?:catat\s+)?(beli|jajan|bayar|terima|dapet|dapat|masuk)\s+([^\d\n]{1,100}?)\s+(?:rp\.?\s*)?(\d{1,3}(?:\.\d{3})+|\d{1,9})\s*(k|rb|ribu|jt|juta)?(?:\s+(?:pakai|pake|dari|via|ke)\s+([a-z0-9 \-]{2,40}))?\s*$/iu';
        if (preg_match($pattern, $trimmed, $matches) !== 1) {
            return null;
        }

        $verb = mb_strtolower($matches[1]);
        $type = in_array($verb, ['terima', 'dapet', 'dapat', 'masuk'], true)
            ? TransactionType::Income
            : TransactionType::Expense;

        $description = trim($matches[2]);
        $amount = $this->normalizeAmount($matches[3], (string) ($matches[4] ?? ''));

        if ($description === '' || $amount === null || preg_match('/\b(?:dan|atau|kemarin|besok|tanggal)\b/iu', $description)) {
            return null;
        }

        $accountHint = isset($matches[5]) && trim($matches[5]) !== '' ? trim($matches[5]) : null;

        return [
            'type' => $type,
            'description' => $description,
            'amount' => $amount,
            'account_hint' => $accountHint,
            'date_offset' => $dateOffset,
        ];
    }

    private function normalizeAmount(string $rawNumber, string $rawUnit): ?string
    {
        $number = (int) str_replace('.', '', $rawNumber);
        $unit = mb_strtolower($rawUnit);
        $multiplier = match ($unit) {
            'k', 'rb', 'ribu' => 1000,
            'jt', 'juta' => 1000000,
            default => 1,
        };
        $amount = $number * $multiplier;

        if ($amount <= 0 || $amount > 100000000000) {
            return null;
        }

        return (string) $amount;
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\AI\Providers;

use App\Domains\AI\DTOs\AiExtractionResponse;

final class DeterministicExtractionFallback
{
    public function extract(string $text): ?AiExtractionResponse
    {
        $normalized = trim($text);
        if ($normalized === '') {
            return null;
        }

        $amount = $this->extractAmount($normalized);
        if ($amount === null) {
            return null;
        }

        $date = $this->extractDate($normalized);
        $reference = $this->extractReference($normalized);
        $paymentStatus = $this->extractExplicitPaymentStatus($normalized);
        $type = str_contains(strtolower($normalized), 'refund') ? 'refund' : 'expense';
        $currency = str_contains(strtoupper($normalized), 'USD') ? 'USD' : 'IDR';

        return new AiExtractionResponse(
            provider: 'deterministic',
            model: 'deterministic-v1',
            rawPayload: [
                'transaction_type' => $type,
                'merchant' => null,
                'transaction_date' => $date,
                'amount' => $amount,
                'currency' => $currency,
                'description' => mb_substr(preg_replace('/\s+/', ' ', $normalized) ?? '', 0, 200),
                'payment_status' => $paymentStatus,
                'payment_method' => null,
                'reference' => $reference,
                'tax_amount' => null,
                'fee_amount' => null,
                'suggested_category' => null,
                'confidence' => 0.70,
            ],
        );
    }

    private function extractAmount(string $text): ?string
    {
        // Match IDR/Rp 350.000,00 or 350000.00 or 350,000
        if (preg_match('/(?:IDR|Rp\.?)\s*([0-9][0-9.,]*)/i', $text, $matches) === 1) {
            return $this->normalizeNumber($matches[1]);
        }

        if (preg_match('/\bUSD\s*([0-9][0-9.,]*)/i', $text, $matches) === 1) {
            return $this->normalizeNumber($matches[1]);
        }

        return null;
    }

    private function normalizeNumber(string $raw): ?string
    {
        $clean = trim($raw);
        // Handle Indonesian format like 150.000 or 150.000,00
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $clean) === 1) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        } else {
            $clean = str_replace(',', '', $clean);
        }

        if (! is_numeric($clean) || bccomp($clean, '0', 2) <= 0) {
            return null;
        }

        return bcadd($clean, '0', 2);
    }

    private function extractDate(string $text): ?string
    {
        if (preg_match('/\b(20\d{2}-\d{2}-\d{2})\b/', $text, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    private function extractReference(string $text): ?string
    {
        if (preg_match('/\b((?:INV|REF|TRX)-[A-Z0-9-]{3,40})\b/i', $text, $matches) === 1) {
            return strtoupper($matches[1]);
        }

        return null;
    }

    private function extractExplicitPaymentStatus(string $text): ?string
    {
        $lower = strtolower($text);
        if (preg_match('/\b(paid|lunas|berhasil)\b/', $lower) === 1) {
            return 'paid';
        }
        if (preg_match('/\b(unpaid|belum dibayar)\b/', $lower) === 1) {
            return 'unpaid';
        }

        return null;
    }
}

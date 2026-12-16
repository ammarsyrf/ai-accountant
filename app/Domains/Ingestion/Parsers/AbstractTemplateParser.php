<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Parsers;

use App\Domains\Ingestion\Parsers\Concerns\ParsesAmounts;

abstract class AbstractTemplateParser implements EmailParser
{
    use ParsesAmounts;

    /**
     * Substrings that mark a money-in movement. Bare "kredit"/"debit" are
     * deliberately excluded: they appear in card *names* ("Kartu Kredit",
     * "Kartu Debit") far more often than as a direction signal.
     */
    private const CREDIT_MARKERS = [
        'dana masuk',
        'transfer masuk',
        'uang masuk',
        'kredit masuk',
        'penerimaan dana',
        'anda menerima',
        'menerima transfer',
        'pengembalian dana',
        'refund',
        'cashback',
        'gaji',
        'penghasilan',
    ];

    /** Substrings that mark a money-out movement. */
    private const DEBIT_MARKERS = [
        'pembayaran',
        'pembelian',
        'penarikan',
        'pengeluaran',
        'transfer keluar',
        'membayar',
        'dibayar',
        'berhasil bayar',
        'top up',
        'topup',
        'tarik tunai',
        'belanja',
        'transaksi berhasil',
    ];

    protected function detectDirection(string $haystack): string
    {
        $lower = strtolower($haystack);

        $creditScore = 0;
        foreach (self::CREDIT_MARKERS as $marker) {
            if (str_contains($lower, $marker)) {
                $creditScore++;
            }
        }

        $debitScore = 0;
        foreach (self::DEBIT_MARKERS as $marker) {
            if (str_contains($lower, $marker)) {
                $debitScore++;
            }
        }

        // Ambiguous or debit-leaning defaults to expense, the common case for
        // transaction alerts.
        return $creditScore > $debitScore ? 'credit' : 'debit';
    }

    /**
     * Extract the first currency-marked amount. Handles "IDR68,500.00",
     * "Rp 150.000", "IDR 45.000,00".
     *
     * @return array{amount: string, currency: string}|null
     */
    protected function extractCurrencyAmount(string $text): ?array
    {
        if (preg_match('/(IDR|Rp\.?|USD|SGD|EUR|GBP|MYR|AUD)\s*([0-9][0-9.,]*)/i', $text, $m) !== 1) {
            return null;
        }

        $currency = strtoupper(rtrim($m[1], '.'));
        if ($currency === 'RP') {
            $currency = 'IDR';
        }

        $amount = $this->normalizeAmount($m[2], $currency);
        if ($amount === null) {
            return null;
        }

        return ['amount' => $this->toMinorUnits($amount, $currency), 'currency' => $currency];
    }

    protected function extractLast4(string $text): ?string
    {
        if (preg_match('/(?:kartu|card|rekening|acct|account|••+|\*\*+)[^\n\d]{0,20}(\d{4})\b/i', $text, $m) === 1) {
            return $m[1];
        }

        if (preg_match('/-(\d{4})\b/', $text, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    /**
     * References must look like identifiers. A bare "NO" prefix is not enough —
     * it matches ordinary words such as "NOTIFIKASI".
     */
    protected function extractReference(string $text): ?string
    {
        // The captured id must contain a digit, so "No. Rekening" is not a reference.
        if (preg_match('/\b(?:no(?:mor)?|id|ref|reference|kode)\s*[.:#]\s*(?=[A-Z\-]*\d)([A-Z0-9][A-Z0-9\-]{3,40})/i', $text, $m) === 1) {
            return strtoupper(trim($m[1]));
        }

        if (preg_match('/\b((?:INV|REF|TRX|TRF)\/[\-A-Z0-9]{3,40})\b/i', $text, $m) === 1) {
            return strtoupper(trim($m[1]));
        }

        return null;
    }

    /**
     * Merchant is the hardest field: bank alerts use "MERCHANT - IDR 68.500"
     * while receipts title-case it. Keep it narrow and prefer null over a guess.
     */
    protected function extractMerchantLabeled(string $text): ?string
    {
        // \b on the leading keyword and a required separator/space after it are
        // what stop "di" inside "Kemang" from being read as a merchant lead-in.
        $patterns = [
            '/(?:merchant|toko|outlet|kepada)\s*[:\-]?\s+([A-Za-z0-9][A-Za-z0-9 .\-_&\']{2,60})/i',
            '/\b(?:pembayaran|pembelian|belanja)\s+(?:di|ke)\s+([A-Za-z0-9][A-Za-z0-9 .\-_&\']{2,60})/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m) !== 1) {
                continue;
            }

            $candidate = trim(preg_replace('/\s+/', ' ', $m[1]) ?? '');
            $candidate = (string) preg_replace('/\s+(?:sebesar|senilai|dengan|pada|tanggal|berhasil).*$/i', '', $candidate);
            $candidate = trim($candidate, " .-_:");
            if ($candidate !== '' && ! is_numeric($candidate)) {
                return mb_substr($candidate, 0, 255);
            }
        }

        return null;
    }

    /**
     * "MERCHANT NAME - IDR68,500.00" as used by card-alert emails.
     */
    protected function extractMerchantBeforeCurrency(string $text): ?string
    {
        if (preg_match('/([A-Z0-9][A-Z0-9 .\-&\/\']{2,60}?)\s*-\s*(?:IDR|Rp\.?|USD|SGD)\s*[0-9]/', $text, $m) !== 1) {
            return null;
        }

        $candidate = trim((string) preg_replace('/\s+/', ' ', $m[1]));
        $candidate = trim($candidate, " .-_:");
        if ($candidate === '' || is_numeric($candidate)) {
            return null;
        }

        return mb_substr($candidate, 0, 255);
    }
}

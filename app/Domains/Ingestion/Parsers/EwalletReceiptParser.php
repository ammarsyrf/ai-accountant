<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Parsers;

/**
 * E-wallet / marketplace receipt parser (GoPay, OVO, DANA, Shopee, GoFood...).
 * These emails usually name the merchant explicitly and state the total, so it
 * can report higher confidence than a bare bank alert.
 */
final class EwalletReceiptParser extends AbstractTemplateParser
{
    /** @var list<string> */
    private const RECEIPT_HINTS = [
        'struk',
        'pesanan',
        'order',
        'pembayaran berhasil',
        'transaksi berhasil',
        'pembayaran anda',
        'detail transaksi',
        'e-receipt',
        'receipt',
    ];

    /** @var list<string> */
    private const SENDER_HINTS = [
        'gopay',
        'gojek',
        'ovo',
        'dana',
        'shopeepay',
        'shopee',
        'tokopedia',
        'grab',
        'blibli',
        'lazada',
        'linkaja',
        'jenius',
        'superbank',
        'kredivo',
        'akulaku',
    ];

    public function slug(): string
    {
        return 'ewallet';
    }

    public function supports(NormalizedEmail $email): bool
    {
        $sender = $email->from;
        foreach (self::SENDER_HINTS as $hint) {
            if (str_contains($sender, $hint)) {
                return true;
            }
        }

        $haystack = strtolower($email->subject.' '.$email->text);
        foreach (self::RECEIPT_HINTS as $hint) {
            if (str_contains($haystack, $hint)) {
                return true;
            }
        }

        return false;
    }

    public function parse(NormalizedEmail $email): ?ParsedTransaction
    {
        $haystack = $email->subject."\n".$email->text;

        $money = $this->extractTotal($email->text) ?? $this->extractCurrencyAmount($haystack);
        if ($money === null) {
            return null;
        }

        $merchant = $this->extractOutletLine($email->text)
            ?? $this->extractMerchantLabeled($email->text)
            ?? $this->extractMerchantBeforeCurrency($email->text);

        return new ParsedTransaction(
            amount: $money['amount'],
            currency: $money['currency'],
            merchant: $merchant,
            occurredAt: $this->parseDate($haystack, $email->receivedAt),
            last4: null,
            direction: $this->detectDirection($haystack),
            reference: $this->extractReference($haystack),
            description: $merchant ?? mb_substr($email->subject !== '' ? $email->subject : 'E-wallet transaction', 0, 200),
            confidence: $merchant !== null ? 0.92 : 0.8,
        );
    }

    /**
     * Prefer an explicit "Total pembayaran Rp68.500" style total over the first
     * amount on the page, which may be a per-item line.
     *
     * @return array{amount: string, currency: string}|null
     */
    private function extractTotal(string $text): ?array
    {
        if (preg_match('/(?:total(?: pembayaran| bayar| pesanan)?|jumlah(?: total)?|grand total)\s*[:\-]?\s*(?:IDR|Rp\.?)\s*([0-9][0-9.,]*)/i', $text, $m) !== 1) {
            return null;
        }

        $amount = $this->normalizeAmount($m[1], 'IDR');
        if ($amount === null) {
            return null;
        }

        return ['amount' => $this->toMinorUnits($amount, 'IDR'), 'currency' => 'IDR'];
    }

    /**
     * Receipts print the outlet on the line directly after the "GoFood" /
     * "GoRide" service name, before the item list.
     */
    private function extractOutletLine(string $text): ?string
    {
        if (preg_match('/(?:GoFood|GoRide|GoSend|GoMart)\s*\n\s*(.+?)(?:\n|$)/u', $text, $m) !== 1) {
            return null;
        }

        $outlet = trim($m[1]);
        if ($outlet === '' || preg_match('/^\d/', $outlet) === 1) {
            return null;
        }

        return mb_substr($outlet, 0, 255);
    }
}

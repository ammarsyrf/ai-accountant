<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Parsers;

final class OcbcCardAlertParser extends AbstractTemplateParser
{
    public function slug(): string
    {
        return 'ocbc_card_alert';
    }

    public function supports(NormalizedEmail $email): bool
    {
        $from = strtolower($email->from);

        return str_contains($from, 'ocbc.id') || str_contains($from, 'ocbcnisp.com');
    }

    public function parse(NormalizedEmail $email): ?ParsedTransaction
    {
        $haystack = $email->subject."\n".$email->text;
        $extracted = $this->extractCurrencyAmount($haystack);

        if ($extracted === null) {
            return null;
        }

        $merchant = preg_match('/(?:di|at|merchant)\s*[:\-]\s*([A-Z0-9][A-Za-z0-9\s&\.\-\/]{2,40})/i', $haystack, $m) === 1
            ? trim($m[1])
            : $this->extractMerchantBeforeCurrency($email->text);
        $last4 = preg_match('/akhir\s+(\d{4})/i', $haystack, $l4) === 1 ? $l4[1] : null;
        $ref = preg_match('/referensi\s*[:\-]\s*([A-Z0-9\-]+)/i', $haystack, $rf) === 1 ? $rf[1] : null;

        return new ParsedTransaction(
            amount: $extracted['amount'],
            currency: $extracted['currency'],
            merchant: $merchant,
            occurredAt: $this->parseDate($haystack, $email->receivedAt) ?? $email->receivedAt->toDateString(),
            last4: $last4,
            direction: $this->detectDirection($haystack),
            reference: $ref,
            description: $merchant ?? 'OCBC Card Transaction',
            confidence: 0.95,
        );
    }
}

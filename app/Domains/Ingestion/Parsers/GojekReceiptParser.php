<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Parsers;

final class GojekReceiptParser extends AbstractTemplateParser
{
    public function slug(): string
    {
        return 'gojek_receipt';
    }

    public function supports(NormalizedEmail $email): bool
    {
        $from = strtolower($email->from);

        return str_contains($from, 'gojek.com') || str_contains($from, 'gopay.co.id');
    }

    public function parse(NormalizedEmail $email): ?ParsedTransaction
    {
        $haystack = $email->subject."\n".$email->text;
        $extracted = $this->extractCurrencyAmount($haystack);

        if ($extracted === null) {
            return null;
        }

        $merchant = preg_match('/(?:merchant|restoran|outlet|order\s+from)\s*[:\-]\s*([A-Za-z0-9][A-Za-z0-9\s&\.\-\/]{2,40})/i', $haystack, $m) === 1
            ? trim($m[1])
            : 'Gojek';
        $ref = preg_match('/order\s+id\s*[:\-]\s*([A-Z0-9\-]+)/i', $haystack, $rf) === 1 ? $rf[1] : null;

        return new ParsedTransaction(
            amount: $extracted['amount'],
            currency: $extracted['currency'],
            merchant: $merchant,
            occurredAt: $email->receivedAt?->toDateString() ?? now('Asia/Jakarta')->toDateString(),
            last4: null,
            direction: $this->detectDirection($haystack),
            reference: $ref,
            description: $merchant,
            confidence: 0.92,
        );
    }
}

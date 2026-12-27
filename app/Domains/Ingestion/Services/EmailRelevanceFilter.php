<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Services;

use App\Domains\Ingestion\DTOs\FetchedEmailMessage;
use App\Domains\Ingestion\Models\SenderRegistry;

final class EmailRelevanceFilter
{
    private const FINANCIAL_ACTIVITY_PATTERN = '/\b(receipt|invoice|payment|transaction|transaksi|pembayaran|transfer|mutasi|e-?statement|statement|tagihan|struk|debit|kredit|credit note|top ?up|redemption|dividend|dividen|deposit|withdrawal|bukti transaksi|order confirmation|refund|bill|payout|settlement)\b/i';

    public function isRelevant(FetchedEmailMessage $message): bool
    {
        $senderDomain = $this->extractSenderDomain((string) ($message->sender ?? ''));
        if ($senderDomain === null) {
            return false;
        }

        if ($senderDomain === 'steampowered.com' && preg_match('/thank you for your steam purchase/i', (string) $message->subject) === 1) {
            return true;
        }

        // Fast-path: known providers in SenderRegistry (adaptive knowledge base) or config.
        $knownDomains = array_unique(array_merge(
            SenderRegistry::activeFromPatterns(),
            config('ingestion.provider_domains', []),
        ));

        foreach ($knownDomains as $domain) {
            $domain = strtolower(trim((string) $domain));
            if ($domain === '') {
                continue;
            }

            if ($senderDomain === $domain || str_ends_with($senderDomain, '.'.$domain)) {
                return true;
            }
        }

        // Universal fallback: accept any previously unseen provider worldwide when the message
        // carries BOTH a real financial activity signal AND an explicit currency + amount.
        return $this->hasUniversalTransactionEvidence($message);
    }

    private function hasUniversalTransactionEvidence(FetchedEmailMessage $message): bool
    {
        $text = trim(implode("\n", array_filter([
            $message->subject,
            $message->snippet,
            $message->body,
        ], static fn (?string $part): bool => $part !== null && trim($part) !== '')));

        if ($text === '') {
            return false;
        }

        return preg_match(self::FINANCIAL_ACTIVITY_PATTERN, $text) === 1
            && preg_match($this->buildCurrencyAmountPattern(), $text) === 1;
    }

    private function buildCurrencyAmountPattern(): string
    {
        /** @var list<string> $codes */
        $codes = config('ai.supported_currencies', ['IDR', 'USD']);
        $escapedCodes = array_map(static fn (string $c): string => preg_quote(strtoupper(trim($c)), '/'), $codes);
        $codeGroup = implode('|', array_filter($escapedCodes));
        $wordPrefix = '\b(?:'.$codeGroup.'|Rp\.?|RM|SFr\.?|RMB)\s*[\d][\d.,]*';
        $symbolPrefix = '(?:US\$|S\$|HK\$|C\$|A\$|CN¥|JP¥|\$|€|£|¥|₩|฿)\s*[\d][\d.,]*';
        $codeSuffix = '[\d][\d.,]*\s*(?:'.$codeGroup.')\b';

        return '/(?:'.$wordPrefix.'|'.$symbolPrefix.'|'.$codeSuffix.')/i';
    }

    private function extractSenderDomain(string $sender): ?string
    {
        $address = $sender;
        if (preg_match('/<([^>]+)>/', $sender, $matches) === 1) {
            $address = $matches[1];
        }

        $address = trim($address);
        $atPos = strrpos($address, '@');
        if ($atPos === false) {
            return null;
        }

        $domain = strtolower(trim(substr($address, $atPos + 1), " \t\n\r\0\x0B>"));

        return $domain !== '' ? $domain : null;
    }
}

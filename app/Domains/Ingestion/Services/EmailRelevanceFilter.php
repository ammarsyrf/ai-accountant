<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Services;

use App\Domains\Ingestion\DTOs\FetchedEmailMessage;

final class EmailRelevanceFilter
{
    public function isRelevant(FetchedEmailMessage $message): bool
    {
        $senderDomain = $this->extractSenderDomain((string) ($message->sender ?? ''));
        if ($senderDomain === null) {
            return false;
        }

        /** @var list<string> $domains */
        $domains = config('ingestion.provider_domains', []);
        foreach ($domains as $domain) {
            $domain = strtolower(trim((string) $domain));
            if ($domain === '') {
                continue;
            }

            if ($senderDomain === $domain || str_ends_with($senderDomain, '.'.$domain)) {
                return true;
            }
        }

        return false;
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

<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Services;

use App\Domains\Ingestion\Connectors\GmailMessageFetcher;
use App\Domains\Ingestion\Connectors\OutlookMessageFetcher;
use App\Domains\Ingestion\Contracts\EmailMessageFetcherContract;
use App\Domains\Integrations\Exceptions\IntegrationException;

final class EmailFetcherRegistry
{
    public function __construct(
        private readonly GmailMessageFetcher $gmail,
        private readonly OutlookMessageFetcher $outlook,
    ) {}

    public function forProvider(string $provider): EmailMessageFetcherContract
    {
        return match ($provider) {
            'gmail' => $this->gmail,
            'outlook' => $this->outlook,
            default => throw new IntegrationException("Unsupported email fetcher provider: {$provider}."),
        };
    }
}

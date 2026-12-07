<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Contracts;

use App\Domains\Ingestion\DTOs\EmailFetchBatch;
use App\Domains\Integrations\Models\ConnectedAccount;

interface EmailMessageFetcherContract
{
    public function provider(): string;

    public function fetchMessages(
        ConnectedAccount $account,
        string $accessToken,
        ?string $cursor,
        int $limit = 50,
    ): EmailFetchBatch;
}

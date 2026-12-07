<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\DTOs;

final readonly class EmailFetchBatch
{
    /**
     * @param  list<FetchedEmailMessage>  $messages
     */
    public function __construct(
        public array $messages,
        public ?string $nextCursor,
        public bool $hasMore = false,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Domains\Accounting\DTOs;

use Carbon\CarbonInterface;

final readonly class PostJournalData
{
    /**
     * @param  list<JournalLineData>  $lines
     */
    public function __construct(
        public CarbonInterface $entryDate,
        public string $description,
        public string $idempotencyKey,
        public array $lines,
        public string $currencyCode = 'IDR',
        public ?int $transactionId = null,
        public ?int $reversalOfId = null,
        public ?string $reversalReason = null,
    ) {}
}

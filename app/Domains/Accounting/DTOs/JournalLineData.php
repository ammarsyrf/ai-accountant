<?php

declare(strict_types=1);

namespace App\Domains\Accounting\DTOs;

use App\Support\Money\MoneyDecimal;

final readonly class JournalLineData
{
    public function __construct(
        public int $chartOfAccountId,
        public MoneyDecimal $debit,
        public MoneyDecimal $credit,
        public ?string $description = null,
    ) {}
}

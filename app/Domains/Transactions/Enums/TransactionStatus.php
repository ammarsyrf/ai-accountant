<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Enums;

enum TransactionStatus: string
{
    case Candidate = 'candidate';
    case Confirmed = 'confirmed';
    case Posted = 'posted';
    case Reversed = 'reversed';
    case Excluded = 'excluded';
}

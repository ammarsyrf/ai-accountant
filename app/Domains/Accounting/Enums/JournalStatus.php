<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Enums;

enum JournalStatus: string
{
    case Draft = 'draft';
    case Posted = 'posted';
    case Reversed = 'reversed';
}

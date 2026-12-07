<?php

declare(strict_types=1);

namespace App\Domains\Imports\Enums;

enum ImportRowStatus: string
{
    case Pending = 'pending';
    case Valid = 'valid';
    case Invalid = 'invalid';
    case Duplicate = 'duplicate';
    case Committed = 'committed';
    case Skipped = 'skipped';
}

<?php

declare(strict_types=1);

namespace App\Domains\Imports\Enums;

enum ImportBatchStatus: string
{
    case Created = 'created';
    case Uploaded = 'uploaded';
    case Mapped = 'mapped';
    case Validated = 'validated';
    case Committed = 'committed';
    case Cancelled = 'cancelled';
}

<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Enums;

enum SourceMessageStatus: string
{
    case Pending = 'pending';
    case FilteredOut = 'filtered_out';
    case Queued = 'queued';
    case Processed = 'processed';
    case Failed = 'failed';
}

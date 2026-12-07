<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Enums;

enum IngestionEventStatus: string
{
    case Recorded = 'recorded';
    case Skipped = 'skipped';
    case Processed = 'processed';
    case Failed = 'failed';
}

<?php

declare(strict_types=1);

namespace App\Domains\Documents\Enums;

enum DocumentStatus: string
{
    case Uploaded = 'uploaded';
    case Processing = 'processing';
    case Extracted = 'extracted';
    case Failed = 'failed';
    case Quarantined = 'quarantined';
}

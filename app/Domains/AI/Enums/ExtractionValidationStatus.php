<?php

declare(strict_types=1);

namespace App\Domains\AI\Enums;

enum ExtractionValidationStatus: string
{
    case Pending = 'pending';
    case Valid = 'valid';
    case Invalid = 'invalid';
    case SkippedAiDisabled = 'skipped_ai_disabled';
    case Failed = 'failed';
}

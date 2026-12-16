<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Parsers\Contracts;

use App\Domains\Documents\Models\Document;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Ingestion\Parsers\NormalizedEmail;
use App\Domains\Ingestion\Parsers\ParsedTransaction;

interface LlmExtractor
{
    public function extract(NormalizedEmail $email, ?SourceMessage $message = null, ?Document $document = null): ?ParsedTransaction;
}

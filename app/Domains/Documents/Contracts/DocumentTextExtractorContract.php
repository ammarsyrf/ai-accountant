<?php

declare(strict_types=1);

namespace App\Domains\Documents\Contracts;

use App\Domains\Documents\DTOs\DocumentExtractionOutput;

interface DocumentTextExtractorContract
{
    public function supports(string $mimeType): bool;

    public function extract(string $absolutePath, string $mimeType): DocumentExtractionOutput;
}

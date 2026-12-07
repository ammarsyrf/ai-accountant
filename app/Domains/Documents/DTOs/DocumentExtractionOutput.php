<?php

declare(strict_types=1);

namespace App\Domains\Documents\DTOs;

final readonly class DocumentExtractionOutput
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public string $text,
        public string $method,
        public array $metadata = [],
    ) {}
}

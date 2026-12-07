<?php

declare(strict_types=1);

namespace App\Domains\AI\DTOs;

final readonly class AiExtractionResponse
{
    /**
     * @param  array<string, mixed>  $rawPayload
     */
    public function __construct(
        public string $provider,
        public string $model,
        public array $rawPayload,
        public int $promptTokens = 0,
        public int $completionTokens = 0,
        public int $totalTokens = 0,
    ) {}
}

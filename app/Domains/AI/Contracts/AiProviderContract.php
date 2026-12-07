<?php

declare(strict_types=1);

namespace App\Domains\AI\Contracts;

use App\Domains\AI\DTOs\AiExtractionResponse;

interface AiProviderContract
{
    public function provider(): string;

    /**
     * @param  array<string, mixed>  $context
     */
    public function extractStructured(string $untrustedText, array $context = []): AiExtractionResponse;
}

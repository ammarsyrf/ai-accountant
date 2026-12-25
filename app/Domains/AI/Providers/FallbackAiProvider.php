<?php

declare(strict_types=1);

namespace App\Domains\AI\Providers;

use App\Domains\AI\Contracts\AiProviderContract;
use App\Domains\AI\DTOs\AiExtractionResponse;
use App\Domains\AI\Exceptions\AiProviderException;
use Illuminate\Support\Facades\Log;

final class FallbackAiProvider implements AiProviderContract
{
    private const FALLBACK_ERROR_CODES = [
        'RATE_LIMITED',
        'QUOTA_EXCEEDED',
        'TIMEOUT',
        'PROVIDER_ERROR',
        'AI_DISABLED',
    ];

    public function __construct(
        private readonly GeminiProvider $primary,
        private readonly OpenAiCompatibleProvider $fallback,
    ) {}

    public function provider(): string
    {
        return $this->primary->provider();
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function extractStructured(string $untrustedText, array $context = []): AiExtractionResponse
    {
        try {
            return $this->primary->extractStructured($untrustedText, $context);
        } catch (AiProviderException $e) {
            if (! $this->fallback->isConfigured() || ! in_array($e->errorCode, self::FALLBACK_ERROR_CODES, true)) {
                throw $e;
            }

            Log::warning('Primary AI provider failed; switching to fallback provider.', [
                'primary' => $this->primary->provider(),
                'fallback' => $this->fallback->provider(),
                'error_code' => $e->errorCode,
            ]);

            return $this->fallback->extractStructured($untrustedText, $context);
        }
    }
}

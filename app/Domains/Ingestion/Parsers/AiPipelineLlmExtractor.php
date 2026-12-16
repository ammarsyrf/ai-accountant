<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Parsers;

use App\Domains\AI\Services\AiExtractionPipelineService;
use App\Domains\Documents\Models\Document;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Ingestion\Parsers\Contracts\LlmExtractor;

/**
 * Adapter wrapping AiExtractionPipelineService behind the LlmExtractor contract.
 */
final class AiPipelineLlmExtractor implements LlmExtractor
{
    public function __construct(
        private readonly AiExtractionPipelineService $pipeline,
    ) {}

    public function extract(NormalizedEmail $email, ?SourceMessage $message = null, ?Document $document = null): ?ParsedTransaction
    {
        if ($message === null || $document === null) {
            return null;
        }

        $result = $this->pipeline->processSourceMessage($message, $document);
        $item = $result->items()->first();

        if ($item === null) {
            return null;
        }

        $confidence = (float) ($item->confidence_score ?? 0.5);

        return new ParsedTransaction(
            amount: (string) $item->amount,
            currency: (string) ($item->currency ?: 'IDR'),
            merchant: $item->merchant_name,
            occurredAt: $item->transaction_date?->toDateString() ?? now('Asia/Jakarta')->toDateString(),
            last4: null,
            direction: $item->transaction_type === 'income' ? 'credit' : 'debit',
            reference: null,
            description: (string) ($item->description ?: $item->merchant_name ?: $email->subject),
            confidence: $confidence,
        );
    }
}

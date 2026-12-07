<?php

declare(strict_types=1);

namespace App\Domains\AI\Services;

use App\Domains\AI\Contracts\AiProviderContract;
use App\Domains\AI\DTOs\AiExtractionResponse;
use App\Domains\AI\Enums\ExtractionValidationStatus;
use App\Domains\AI\Exceptions\AiProviderException;
use App\Domains\AI\Models\ExtractionItem;
use App\Domains\AI\Models\ExtractionResult;
use App\Domains\AI\Providers\DeterministicExtractionFallback;
use App\Domains\Documents\Models\Document;
use App\Domains\Identity\Services\AuditLogger;
use App\Models\User;
use Illuminate\Http\Request;

final class AiExtractionPipelineService
{
    public function __construct(
        private readonly AiProviderContract $provider,
        private readonly DeterministicExtractionFallback $fallback,
        private readonly ExtractionSchemaValidator $validator,
        private readonly AiBudgetGuard $budgetGuard,
        private readonly AuditLogger $audit,
    ) {}

    public function extractFromDocument(User $owner, Document $document, ?Request $request = null): ExtractionResult
    {
        $rawText = trim((string) ($document->extracted_text ?? ''));
        $text = config('ai.redact_sensitive_inputs', true)
            ? $this->redactSecrets($rawText)
            : $rawText;

        $aiEnabled = (bool) config('ai.enabled', false)
            && (string) config('ai.gemini.api_key', '') !== '';

        if (! $aiEnabled) {
            return $this->runFallbackOrSkip($owner, $document, $text, 'AI_DISABLED', 'AI extraction is disabled.', $request);
        }

        try {
            $this->budgetGuard->ensureWithinBudget($owner);

            $response = $this->provider->extractStructured($text, [
                'document_type' => $document->document_type->value,
                'filename' => $document->original_filename,
            ]);

            $this->budgetGuard->recordUsage(
                owner: $owner,
                provider: $response->provider,
                model: $response->model,
                feature: 'document_extraction',
                promptTokens: $response->promptTokens,
                completionTokens: $response->completionTokens,
                totalTokens: $response->totalTokens,
                status: 'success',
            );

            return $this->persistValidatedResponse($owner, $document, $response, $request);
        } catch (AiProviderException $e) {
            $this->budgetGuard->recordUsage(
                owner: $owner,
                provider: $this->provider->provider(),
                model: (string) config('ai.gemini.model', 'gemini-2.5-flash'),
                feature: 'document_extraction',
                promptTokens: 0,
                completionTokens: 0,
                totalTokens: 0,
                status: 'error',
                errorCode: $e->errorCode,
            );

            $result = ExtractionResult::query()->create([
                'user_id' => $owner->id,
                'document_id' => $document->id,
                'source_message_id' => $document->source_message_id,
                'provider' => $this->provider->provider(),
                'model' => (string) config('ai.gemini.model', 'gemini-2.5-flash'),
                'prompt_version' => (string) config('ai.prompt_version', 'v1'),
                'schema_version' => (string) config('ai.schema_version', '1.0'),
                'validation_status' => ExtractionValidationStatus::Failed,
                'error_code' => $e->errorCode,
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
                'processed_at' => now(),
            ]);

            $this->audit->record(
                action: 'ai.extraction_failed',
                actor: $owner,
                auditable: $result,
                newValues: ['error_code' => $e->errorCode],
                request: $request,
            );

            return $result;
        }
    }

    private function runFallbackOrSkip(
        User $owner,
        Document $document,
        string $text,
        string $reasonCode,
        string $reasonMessage,
        ?Request $request,
    ): ExtractionResult {
        $fallbackResponse = $this->fallback->extract($text);
        if ($fallbackResponse !== null) {
            return $this->persistValidatedResponse($owner, $document, $fallbackResponse, $request);
        }

        return ExtractionResult::query()->create([
            'user_id' => $owner->id,
            'document_id' => $document->id,
            'source_message_id' => $document->source_message_id,
            'provider' => 'none',
            'model' => 'disabled',
            'prompt_version' => (string) config('ai.prompt_version', 'v1'),
            'schema_version' => (string) config('ai.schema_version', '1.0'),
            'validation_status' => ExtractionValidationStatus::SkippedAiDisabled,
            'error_code' => $reasonCode,
            'error_message' => $reasonMessage,
            'processed_at' => now(),
        ]);
    }

    private function persistValidatedResponse(
        User $owner,
        Document $document,
        AiExtractionResponse $response,
        ?Request $request,
    ): ExtractionResult {
        $validation = $this->validator->validate($response->rawPayload);
        $status = $validation['valid']
            ? ExtractionValidationStatus::Valid
            : ExtractionValidationStatus::Invalid;

        $normalized = $validation['normalized'];

        $result = ExtractionResult::query()->create([
            'user_id' => $owner->id,
            'document_id' => $document->id,
            'source_message_id' => $document->source_message_id,
            'provider' => $response->provider,
            'model' => $response->model,
            'prompt_version' => (string) config('ai.prompt_version', 'v1'),
            'schema_version' => (string) config('ai.schema_version', '1.0'),
            'extracted_json' => $response->rawPayload,
            'confidence' => $normalized['confidence'],
            'validation_status' => $status,
            'validation_errors' => $validation['errors'] !== [] ? $validation['errors'] : null,
            'processed_at' => now(),
        ]);

        if ($validation['valid']) {
            ExtractionItem::query()->create([
                'extraction_result_id' => $result->id,
                'user_id' => $owner->id,
                'transaction_type' => $normalized['transaction_type'],
                'merchant' => $normalized['merchant'],
                'transaction_date' => $normalized['transaction_date'],
                'amount' => $normalized['amount'],
                'currency' => $normalized['currency'],
                'description' => $normalized['description'],
                'payment_status' => $normalized['payment_status'],
                'payment_method' => $normalized['payment_method'],
                'reference' => $normalized['reference'],
                'tax_amount' => $normalized['tax_amount'],
                'fee_amount' => $normalized['fee_amount'],
                'suggested_category' => $normalized['suggested_category'],
                'confidence' => $normalized['confidence'],
                'validation_status' => 'valid',
                'raw_item_json' => $response->rawPayload,
            ]);
        }

        $this->audit->record(
            action: 'ai.extraction_completed',
            actor: $owner,
            auditable: $result,
            newValues: [
                'provider' => $response->provider,
                'model' => $response->model,
                'validation_status' => $status->value,
            ],
            request: $request,
        );

        return $result->load('items');
    }

    private function redactSecrets(string $text): string
    {
        $patterns = [
            '/Bearer\s+[A-Za-z0-9._-]+/i' => 'Bearer [REDACTED]',
            '/\bAIza[0-9A-Za-z\-_]{20,}\b/' => '[REDACTED_API_KEY]',
            '/\b(?:password|pin|otp)\s*[:=]\s*\S+/i' => '[REDACTED_CREDENTIAL]',
        ];

        return (string) preg_replace(array_keys($patterns), array_values($patterns), $text);
    }
}

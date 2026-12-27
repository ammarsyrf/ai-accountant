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
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Ingestion\Parsers\NormalizedEmail;
use App\Domains\Ingestion\Parsers\ParserPipeline;
use App\Domains\Ingestion\Parsers\SteamReceiptParser;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class AiExtractionPipelineService
{
    public function __construct(
        private readonly AiProviderContract $provider,
        private readonly DeterministicExtractionFallback $fallback,
        private readonly ExtractionSchemaValidator $validator,
        private readonly AiBudgetGuard $budgetGuard,
        private readonly AuditLogger $audit,
        private readonly ParserPipeline $parserPipeline,
    ) {}

    public function extractFromDocument(
        User $owner,
        Document $document,
        ?Request $request = null,
        bool $force = false,
    ): ExtractionResult {
        if (! $force) {
            $existing = ExtractionResult::query()
                ->with('items')
                ->where('user_id', $owner->id)
                ->where('document_id', $document->id)
                ->where('validation_status', ExtractionValidationStatus::Valid)
                ->where(static function ($query): void {
                    $query->whereNull('error_code')
                        ->orWhere('error_code', '!=', 'PARTIAL_CHUNK_FAILURE');
                })
                ->whereHas('items')
                ->latest('id')
                ->first();

            if ($existing instanceof ExtractionResult) {
                return $existing;
            }
        }

        return $this->extractText(
            owner: $owner,
            rawText: (string) ($document->extracted_text ?? ''),
            documentId: $document->id,
            sourceMessageId: $document->source_message_id,
            context: [
                'document_type' => $document->document_type->value,
                'filename' => $document->original_filename,
            ],
            feature: 'document_extraction',
            request: $request,
        );
    }

    public function extractFromSourceMessage(User $owner, SourceMessage $message, ?Request $request = null): ExtractionResult
    {
        $rawText = $message->parsableText();

        // Template parsers first (fast, deterministic, no token cost); the LLM is
        // consulted only when no template recognised the format (PRD FR-11/12).
        $normalized = NormalizedEmail::fromMessage(
            $message->sender,
            $message->subject,
            $rawText,
            $message->received_at !== null ? CarbonImmutable::instance($message->received_at) : null,
        );

        $parsed = $this->parserPipeline->run($normalized);
        if ($parsed !== null) {
            return $this->persistValidatedResponse($owner, null, $message->id, $parsed['response'], $request);
        }

        if ((new SteamReceiptParser)->supports($normalized)) {
            return ExtractionResult::query()->create([
                'user_id' => $owner->id,
                'source_message_id' => $message->id,
                'provider' => 'template',
                'model' => 'steam',
                'validation_status' => ExtractionValidationStatus::Failed,
                'error_code' => 'STEAM_RECEIPT_UNPARSED',
                'error_message' => 'Steam receipt requires manual review: item amounts or invoice total could not be verified.',
                'processed_at' => now(),
            ])->load('items');
        }

        // Without AI, an unrecognised email (promo, newsletter, notice) must not
        // become a transaction from whatever "Rp" figure the regex fallback finds.
        if (! $this->isAiConfigured()) {
            return ExtractionResult::query()->create([
                'user_id' => $owner->id,
                'source_message_id' => $message->id,
                'provider' => 'none',
                'model' => 'disabled',
                'prompt_version' => (string) config('ai.prompt_version', 'v2'),
                'schema_version' => (string) config('ai.schema_version', '2.0'),
                'validation_status' => ExtractionValidationStatus::SkippedAiDisabled,
                'error_code' => 'NO_TEMPLATE',
                'error_message' => 'No template parser recognised this email and AI is disabled.',
                'processed_at' => now(),
            ])->load('items');
        }

        return $this->extractText(
            owner: $owner,
            rawText: $rawText,
            documentId: null,
            sourceMessageId: $message->id,
            context: [
                'source' => 'email_message',
                'sender' => $message->sender,
                'subject' => $message->subject,
            ],
            feature: 'email_extraction',
            request: $request,
        );
    }

    private function isAiConfigured(): bool
    {
        if (! (bool) config('ai.enabled', false)) {
            return false;
        }

        if (trim((string) config('ai.gemini.api_key', '')) !== '') {
            return true;
        }

        return (bool) config('ai.fallback.enabled', true)
            && trim((string) config('ai.fallback.api_key', '')) !== ''
            && trim((string) config('ai.fallback.base_url', '')) !== '';
    }

    /**
     * Split long statements on line boundaries with overlap so boundary transactions
     * are not truncated or lost between AI calls.
     *
     * @return list<string>
     */
    public function chunkText(string $text, int $maxChars = 6000, int $overlapLines = 3): array
    {
        $trimmed = trim($text);
        if ($trimmed === '' || mb_strlen($trimmed) <= $maxChars) {
            return [$trimmed];
        }

        $lines = preg_split('/\R/', $trimmed) ?: [$trimmed];
        $chunks = [];
        $currentLines = [];
        $currentLength = 0;

        foreach ($lines as $line) {
            $lineLen = mb_strlen($line) + 1;
            if ($currentLines !== [] && ($currentLength + $lineLen) > $maxChars) {
                $chunks[] = implode("\n", $currentLines);
                $overlap = $overlapLines > 0 ? array_slice($currentLines, -$overlapLines) : [];
                $currentLines = $overlap;
                $currentLength = array_sum(array_map(static fn (string $l): int => mb_strlen($l) + 1, $currentLines));
            }

            $currentLines[] = $line;
            $currentLength += $lineLen;
        }

        if ($currentLines !== []) {
            $chunks[] = implode("\n", $currentLines);
        }

        return $chunks;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function extractText(
        User $owner,
        string $rawText,
        ?int $documentId,
        ?int $sourceMessageId,
        array $context,
        string $feature,
        ?Request $request,
    ): ExtractionResult {
        $trimmed = trim($rawText);
        $text = config('ai.redact_sensitive_inputs', true)
            ? $this->redactSecrets($trimmed)
            : $trimmed;

        $aiEnabled = $this->isAiConfigured();

        if (! $aiEnabled) {
            return $this->runFallbackOrSkip($owner, $documentId, $sourceMessageId, $text, 'AI_DISABLED', 'AI extraction is disabled.', $request);
        }

        $maxChars = max(500, (int) config('ai.gemini.chunk_max_chars', 6000));
        $overlapLines = max(0, (int) config('ai.gemini.chunk_overlap_lines', 3));
        $chunks = $this->chunkText($text, $maxChars, $overlapLines);

        if (count($chunks) === 1) {
            return $this->extractSingleChunk($owner, $chunks[0], $documentId, $sourceMessageId, $context, $feature, $request);
        }

        return $this->extractMultipleChunks($owner, $chunks, $documentId, $sourceMessageId, $context, $feature, $request);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function extractSingleChunk(
        User $owner,
        string $chunkText,
        ?int $documentId,
        ?int $sourceMessageId,
        array $context,
        string $feature,
        ?Request $request,
    ): ExtractionResult {
        try {
            $this->budgetGuard->ensureWithinBudget($owner);

            $response = $this->provider->extractStructured($chunkText, $context);

            $this->budgetGuard->recordUsage(
                owner: $owner,
                provider: $response->provider,
                model: $response->model,
                feature: $feature,
                promptTokens: $response->promptTokens,
                completionTokens: $response->completionTokens,
                totalTokens: $response->totalTokens,
                status: 'success',
            );

            return $this->persistValidatedResponse($owner, $documentId, $sourceMessageId, $response, $request);
        } catch (AiProviderException $e) {
            if ($e->errorCode !== 'QUOTA_EXCEEDED') {
                $this->budgetGuard->recordUsage(
                    owner: $owner,
                    provider: $this->provider->provider(),
                    model: (string) config('ai.gemini.model', 'gemini-3.5-flash-lite'),
                    feature: $feature,
                    promptTokens: 0,
                    completionTokens: 0,
                    totalTokens: 0,
                    status: 'error',
                    errorCode: $e->errorCode,
                );
            }

            $result = ExtractionResult::query()->create([
                'user_id' => $owner->id,
                'document_id' => $documentId,
                'source_message_id' => $sourceMessageId,
                'provider' => $this->provider->provider(),
                'model' => (string) config('ai.gemini.model', 'gemini-3.5-flash-lite'),
                'prompt_version' => (string) config('ai.prompt_version', 'v2'),
                'schema_version' => (string) config('ai.schema_version', '2.0'),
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

    /**
     * @param  list<string>  $chunks
     * @param  array<string, mixed>  $context
     */
    private function extractMultipleChunks(
        User $owner,
        array $chunks,
        ?int $documentId,
        ?int $sourceMessageId,
        array $context,
        string $feature,
        ?Request $request,
    ): ExtractionResult {
        $totalChunks = count($chunks);
        $validItems = [];
        $allErrors = [];
        $rawChunks = [];
        $committedCounts = [];
        $failedChunks = 0;
        $lastErrorCode = null;
        $lastErrorMessage = null;
        $providerName = $this->provider->provider();
        $modelName = (string) config('ai.gemini.model', 'gemini-3.5-flash-lite');

        foreach ($chunks as $index => $chunkText) {
            $chunkNumber = $index + 1;

            try {
                $this->budgetGuard->ensureWithinBudget($owner);

                $response = $this->provider->extractStructured($chunkText, [
                    ...$context,
                    'chunk_index' => $chunkNumber,
                    'chunk_total' => $totalChunks,
                ]);
                $providerName = $response->provider;
                $modelName = $response->model;

                $this->budgetGuard->recordUsage(
                    owner: $owner,
                    provider: $response->provider,
                    model: $response->model,
                    feature: $feature,
                    promptTokens: $response->promptTokens,
                    completionTokens: $response->completionTokens,
                    totalTokens: $response->totalTokens,
                    status: 'success',
                );

                $validation = $this->validator->validateMany($response->rawPayload);
                $rawChunks[] = [
                    'chunk_index' => $chunkNumber,
                    'raw' => $response->rawPayload,
                ];

                foreach ($validation['errors'] as $err) {
                    $allErrors[] = "chunk {$chunkNumber}: {$err}";
                }

                $chunkCounts = [];
                foreach ($validation['items'] as $entry) {
                    if ($entry['errors'] !== [] || $entry['normalized']['amount'] === null) {
                        continue;
                    }

                    $fingerprint = $this->itemFingerprint($entry['normalized']);
                    $seenInChunk = $chunkCounts[$fingerprint] ?? 0;
                    $chunkCounts[$fingerprint] = $seenInChunk + 1;

                    // Deduplicate repeats across overlapping chunk boundaries while preserving
                    // genuinely identical transactions that appear multiple times in the same chunk.
                    if ($seenInChunk < ($committedCounts[$fingerprint] ?? 0)) {
                        continue;
                    }

                    $validItems[] = [
                        'normalized' => $entry['normalized'],
                        'raw' => [
                            ...$entry['raw'],
                            '_chunk_index' => $chunkNumber,
                            '_chunk_total' => $totalChunks,
                        ],
                    ];
                }

                foreach ($chunkCounts as $fingerprint => $count) {
                    $committedCounts[$fingerprint] = max($committedCounts[$fingerprint] ?? 0, $count);
                }
            } catch (AiProviderException $e) {
                $failedChunks++;
                $lastErrorCode = $e->errorCode;
                $lastErrorMessage = mb_substr($e->getMessage(), 0, 500);
                $allErrors[] = "chunk {$chunkNumber}: {$e->errorCode} - {$lastErrorMessage}";

                Log::warning('AI chunk extraction failed.', [
                    'user_id' => $owner->id,
                    'document_id' => $documentId,
                    'source_message_id' => $sourceMessageId,
                    'chunk_index' => $chunkNumber,
                    'chunk_total' => $totalChunks,
                    'error_code' => $e->errorCode,
                ]);
            }
        }

        if ($validItems === [] && $failedChunks === $totalChunks) {
            return ExtractionResult::query()->create([
                'user_id' => $owner->id,
                'document_id' => $documentId,
                'source_message_id' => $sourceMessageId,
                'provider' => $providerName,
                'model' => $modelName,
                'prompt_version' => (string) config('ai.prompt_version', 'v2'),
                'schema_version' => (string) config('ai.schema_version', '2.0'),
                'validation_status' => ExtractionValidationStatus::Failed,
                'validation_errors' => $allErrors,
                'error_code' => $lastErrorCode ?? 'PROVIDER_ERROR',
                'error_message' => $lastErrorMessage,
                'processed_at' => now(),
            ])->load('items');
        }

        $status = $validItems !== [] || $allErrors === []
            ? ExtractionValidationStatus::Valid
            : ExtractionValidationStatus::Invalid;

        $result = ExtractionResult::query()->create([
            'user_id' => $owner->id,
            'document_id' => $documentId,
            'source_message_id' => $sourceMessageId,
            'provider' => $providerName,
            'model' => $modelName,
            'prompt_version' => (string) config('ai.prompt_version', 'v2'),
            'schema_version' => (string) config('ai.schema_version', '2.0'),
            'extracted_json' => [
                'chunk_total' => $totalChunks,
                'failed_chunks' => $failedChunks,
                'transactions_count' => count($validItems),
                'chunks' => $rawChunks,
            ],
            'confidence' => $validItems[0]['normalized']['confidence'] ?? null,
            'validation_status' => $status,
            'validation_errors' => $allErrors !== [] ? $allErrors : null,
            'error_code' => $failedChunks > 0 ? 'PARTIAL_CHUNK_FAILURE' : null,
            'error_message' => $failedChunks > 0 ? "{$failedChunks} of {$totalChunks} chunks failed." : null,
            'processed_at' => now(),
        ]);

        foreach ($validItems as $entry) {
            $this->createExtractionItem($owner, $result, $entry['normalized'], $entry['raw']);
        }

        $this->audit->record(
            action: 'ai.extraction_completed',
            actor: $owner,
            auditable: $result,
            newValues: [
                'provider' => $providerName,
                'model' => $modelName,
                'validation_status' => $status->value,
                'chunk_total' => $totalChunks,
                'failed_chunks' => $failedChunks,
                'items_created' => count($validItems),
            ],
            request: $request,
        );

        return $result->load('items');
    }

    private function runFallbackOrSkip(
        User $owner,
        ?int $documentId,
        ?int $sourceMessageId,
        string $text,
        string $reasonCode,
        string $reasonMessage,
        ?Request $request,
    ): ExtractionResult {
        $fallbackResponse = $this->fallback->extract($text);
        if ($fallbackResponse !== null) {
            return $this->persistValidatedResponse($owner, $documentId, $sourceMessageId, $fallbackResponse, $request);
        }

        return ExtractionResult::query()->create([
            'user_id' => $owner->id,
            'document_id' => $documentId,
            'source_message_id' => $sourceMessageId,
            'provider' => 'none',
            'model' => 'disabled',
            'prompt_version' => (string) config('ai.prompt_version', 'v2'),
            'schema_version' => (string) config('ai.schema_version', '2.0'),
            'validation_status' => ExtractionValidationStatus::SkippedAiDisabled,
            'error_code' => $reasonCode,
            'error_message' => $reasonMessage,
            'processed_at' => now(),
        ]);
    }

    private function persistValidatedResponse(
        User $owner,
        ?int $documentId,
        ?int $sourceMessageId,
        AiExtractionResponse $response,
        ?Request $request,
    ): ExtractionResult {
        $validation = $this->validator->validateMany($response->rawPayload);
        $status = $validation['valid']
            ? ExtractionValidationStatus::Valid
            : ExtractionValidationStatus::Invalid;

        $validItems = [];

        foreach ($validation['items'] as $entry) {
            $normalized = $entry['normalized'];
            if ($entry['errors'] !== [] || $normalized['amount'] === null || bccomp((string) $normalized['amount'], '0', 2) <= 0) {
                continue;
            }

            $validItems[] = $entry;
        }

        $result = ExtractionResult::query()->create([
            'user_id' => $owner->id,
            'document_id' => $documentId,
            'source_message_id' => $sourceMessageId,
            'provider' => $response->provider,
            'model' => $response->model,
            'prompt_version' => (string) config('ai.prompt_version', 'v2'),
            'schema_version' => (string) config('ai.schema_version', '2.0'),
            'extracted_json' => $response->rawPayload,
            'confidence' => $validItems[0]['normalized']['confidence'] ?? null,
            'validation_status' => $status,
            'validation_errors' => $validation['errors'] !== [] ? $validation['errors'] : null,
            'processed_at' => now(),
        ]);

        foreach ($validItems as $entry) {
            $this->createExtractionItem($owner, $result, $entry['normalized'], $entry['raw']);
        }

        $this->audit->record(
            action: 'ai.extraction_completed',
            actor: $owner,
            auditable: $result,
            newValues: [
                'provider' => $response->provider,
                'model' => $response->model,
                'validation_status' => $status->value,
                'items_created' => count($validItems),
            ],
            request: $request,
        );

        return $result->load('items');
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @param  array<string, mixed>  $raw
     */
    private function createExtractionItem(User $owner, ExtractionResult $result, array $normalized, array $raw): void
    {
        if (($normalized['currency_ambiguous'] ?? false) === true) {
            $raw = [
                ...$raw,
                '_currency_ambiguous' => true,
                '_raw_currency' => $normalized['raw_currency'] ?? null,
            ];
        }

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
            'raw_item_json' => $raw,
        ]);
    }

    /**
     * Deterministic fingerprint used to deduplicate overlapping chunk boundaries
     * while preserving distinct transactions that share descriptions but differ in reference/amount/date.
     *
     * @param  array<string, mixed>  $normalized
     */
    private function itemFingerprint(array $normalized): string
    {
        return hash('sha256', implode('|', [
            (string) ($normalized['transaction_date'] ?? ''),
            (string) ($normalized['amount'] ?? ''),
            strtoupper((string) ($normalized['currency'] ?? '')),
            (string) ($normalized['transaction_type'] ?? ''),
            strtolower(trim((string) ($normalized['description'] ?? ''))),
            strtolower(trim((string) ($normalized['reference'] ?? ''))),
            (string) ($normalized['balance_after'] ?? ''),
        ]));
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

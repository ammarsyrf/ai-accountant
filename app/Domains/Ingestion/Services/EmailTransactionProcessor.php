<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Services;

use App\Domains\AI\Enums\ExtractionValidationStatus;
use App\Domains\AI\Models\ExtractionResult;
use App\Domains\AI\Services\AiExtractionPipelineService;
use App\Domains\Ingestion\Enums\SourceMessageStatus;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Reconciliation\Services\ReconciliationService;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

final class EmailTransactionProcessor
{
    public function __construct(
        private readonly AiExtractionPipelineService $pipeline,
        private readonly ReconciliationService $reconciliation,
        private readonly ?EmailAccountResolver $accountResolver = null,
    ) {}

    public function processQueuedForAccount(ConnectedAccount $account): int
    {
        $owner = $account->owner;
        if (! $owner instanceof User) {
            return 0;
        }

        $resolver = $this->accountResolver ?? app(EmailAccountResolver::class);

        $queued = SourceMessage::query()
            ->where('connected_account_id', $account->id)
            ->where('processing_status', SourceMessageStatus::Queued)
            ->orderBy('id')
            ->get();

        $processedCount = 0;

        foreach ($queued as $message) {
            $stage = 'extract';

            try {
                // Retry safety: skip re-extracting only complete valid results; partial failures must retry.
                $existingResult = ExtractionResult::query()
                    ->with('items')
                    ->where('source_message_id', $message->id)
                    ->where('validation_status', ExtractionValidationStatus::Valid)
                    ->where(static function ($query): void {
                        $query->whereNull('error_code')
                            ->orWhere('error_code', '!=', 'PARTIAL_CHUNK_FAILURE');
                    })
                    ->whereHas('items')
                    ->latest('id')
                    ->first();

                $result = $existingResult ?? $this->pipeline->extractFromSourceMessage($owner, $message);

                $stage = 'account_resolve';
                $detectedAccount = $result->items->isNotEmpty()
                    ? $resolver->resolveForMessage($owner, $message)
                    : null;
                $untrustedSource = $result->items->isNotEmpty()
                    && $resolver->isUntrustedMessage($message);

                $stage = 'reconcile';
                foreach ($result->items as $item) {
                    $match = $this->reconciliation->evaluateExtractionItem(
                        $owner,
                        $item,
                        $detectedAccount?->id,
                        null,
                        $untrustedSource,
                    );
                    if ($detectedAccount !== null && $match->matched_transaction_id !== null) {
                        Transaction::query()
                            ->forOwner($owner)
                            ->whereKey($match->matched_transaction_id)
                            ->whereNull('financial_account_id')
                            ->update(['financial_account_id' => $detectedAccount->id]);
                    }
                }

                if ($result->validation_status === ExtractionValidationStatus::Failed) {
                    $message->forceFill([
                        'processing_status' => SourceMessageStatus::Failed,
                    ])->save();

                    continue;
                }

                $message->forceFill([
                    'processing_status' => SourceMessageStatus::Processed,
                ])->save();

                $processedCount++;
            } catch (Throwable $e) {
                $message->forceFill([
                    'processing_status' => SourceMessageStatus::Failed,
                ])->save();

                Log::warning('Email transaction processing failed.', [
                    'user_id' => $owner->id,
                    'connected_account_id' => $account->id,
                    'source_message_id' => $message->id,
                    'stage' => $stage,
                    'exception' => $e::class,
                ]);
            }
        }

        return $processedCount;
    }
}

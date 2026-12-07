<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Services;

use App\Domains\AI\Services\AiExtractionPipelineService;
use App\Domains\Ingestion\Enums\SourceMessageStatus;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Reconciliation\Services\ReconciliationService;
use App\Models\User;
use Throwable;

final class EmailTransactionProcessor
{
    public function __construct(
        private readonly AiExtractionPipelineService $pipeline,
        private readonly ReconciliationService $reconciliation,
    ) {}

    public function processQueuedForAccount(ConnectedAccount $account): int
    {
        $owner = $account->owner;
        if (! $owner instanceof User) {
            return 0;
        }

        $queued = SourceMessage::query()
            ->where('connected_account_id', $account->id)
            ->where('processing_status', SourceMessageStatus::Queued)
            ->orderBy('id')
            ->get();

        $processedCount = 0;

        foreach ($queued as $message) {
            try {
                $result = $this->pipeline->extractFromSourceMessage($owner, $message);
                foreach ($result->items as $item) {
                    $this->reconciliation->evaluateExtractionItem($owner, $item);
                }

                $message->forceFill([
                    'processing_status' => SourceMessageStatus::Processed,
                ])->save();

                $processedCount++;
            } catch (Throwable) {
                // Keep individual message failures isolated from other synced emails.
            }
        }

        return $processedCount;
    }
}

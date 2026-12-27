<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Services;

use App\Domains\Ingestion\DTOs\FetchedEmailMessage;
use App\Domains\Ingestion\Enums\IngestionEventStatus;
use App\Domains\Ingestion\Enums\SourceMessageStatus;
use App\Domains\Ingestion\Models\IngestionEvent;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Models\SyncCursor;
use App\Domains\Integrations\Models\SyncRun;
use Illuminate\Support\Facades\DB;

final class EmailIngestionService
{
    public const CURSOR_KEY = 'email_sync';

    private const MAX_PAGES_PER_RUN = 10;

    public function __construct(
        private readonly EmailFetcherRegistry $fetchers,
        private readonly EmailRelevanceFilter $filter,
    ) {}

    /**
     * @return array{scanned: int, processed: int, has_more: bool}
     */
    public function syncAccount(ConnectedAccount $account, SyncRun $syncRun, string $accessToken, ?int $lookbackDays = null): array
    {
        $fetcher = $this->fetchers->forProvider($account->provider->value);
        $limit = max(1, (int) config('ingestion.batch_limit', 50));

        $cursorKey = $lookbackDays === null ? self::CURSOR_KEY : 'email_backfill_'.$lookbackDays;
        $cursorRecord = SyncCursor::query()
            ->where('connected_account_id', $account->id)
            ->where('cursor_key', $cursorKey)
            ->first();

        $cursor = $cursorRecord?->cursor_value;
        if ($lookbackDays !== null && $cursor === null) {
            $cursor = json_encode(['after_timestamp' => now()->utc()->subDays($lookbackDays)->timestamp], JSON_THROW_ON_ERROR);
        }
        $scanned = 0;
        $processed = 0;
        $page = 0;

        do {
            $batch = $fetcher->fetchMessages($account, $accessToken, $cursor, $limit);

            foreach ($batch->messages as $message) {
                $scanned++;

                if (! $this->filter->isRelevant($message)) {
                    continue;
                }

                if ($this->ingestMessage($account, $syncRun, $message)) {
                    $processed++;
                }
            }

            if ($batch->nextCursor !== null && $batch->nextCursor !== $cursor) {
                SyncCursor::query()->updateOrCreate(
                    [
                        'connected_account_id' => $account->id,
                        'cursor_key' => $cursorKey,
                    ],
                    [
                        'cursor_value' => $batch->nextCursor,
                    ],
                );
                $cursor = $batch->nextCursor;
            }

            $page++;
        } while ($batch->hasMore && $page < self::MAX_PAGES_PER_RUN);

        if ($lookbackDays !== null && ! $batch->hasMore) {
            SyncCursor::query()->where('connected_account_id', $account->id)->where('cursor_key', $cursorKey)->delete();
        }

        return [
            'scanned' => $scanned,
            'processed' => $processed,
            'has_more' => $batch->hasMore,
        ];
    }

    private function ingestMessage(
        ConnectedAccount $account,
        SyncRun $syncRun,
        FetchedEmailMessage $message,
    ): bool {
        return DB::transaction(function () use ($account, $syncRun, $message): bool {
            $sourceMessage = SourceMessage::query()->firstOrCreate(
                [
                    'connected_account_id' => $account->id,
                    'external_message_id' => $message->externalMessageId,
                ],
                [
                    'thread_id' => $message->threadId,
                    'sender' => $message->sender,
                    'subject' => $message->subject,
                    'received_at' => $message->receivedAt,
                    'snippet' => $message->snippet,
                    'body_encrypted' => $message->body,
                    'has_attachments' => $message->attachments !== [],
                    'attachment_metadata' => $message->attachments !== [] ? $message->attachments : null,
                    'payload_hash' => $message->payloadHash(),
                    'processing_status' => SourceMessageStatus::Queued,
                ],
            );

            $idempotencyKey = hash('sha256', "email:{$account->id}:{$message->externalMessageId}");

            $event = IngestionEvent::query()->firstOrCreate(
                [
                    'idempotency_key' => $idempotencyKey,
                ],
                [
                    'user_id' => $account->user_id,
                    'connected_account_id' => $account->id,
                    'source_message_id' => $sourceMessage->id,
                    'sync_run_id' => $syncRun->id,
                    'event_type' => 'email.ingested',
                    'status' => IngestionEventStatus::Recorded,
                    'metadata' => [
                        'provider' => $account->provider->value,
                        'has_attachments' => $sourceMessage->has_attachments,
                        'attachment_count' => count($message->attachments),
                    ],
                    'processed_at' => now(),
                ],
            );

            return $event->wasRecentlyCreated;
        });
    }
}

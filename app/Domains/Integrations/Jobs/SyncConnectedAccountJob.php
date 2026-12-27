<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Jobs;

use App\Domains\Ingestion\Enums\SourceMessageStatus;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Ingestion\Services\EmailIngestionService;
use App\Domains\Ingestion\Services\EmailTransactionProcessor;
use App\Domains\Integrations\Enums\SyncRunStatus;
use App\Domains\Integrations\Models\SyncRun;
use App\Domains\Integrations\Services\OAuthTokenManager;
use App\Domains\Reconciliation\Enums\ReconciliationMatchStatus;
use App\Domains\Reconciliation\Models\ReconciliationMatch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class SyncConnectedAccountJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 300];

    public ?int $lookbackDays = null;

    public function __construct(
        public readonly int $syncRunId,
        ?int $lookbackDays = null,
    ) {
        $this->lookbackDays = $lookbackDays;
    }

    public function handle(
        OAuthTokenManager $tokenManager,
        ?EmailIngestionService $ingestionService = null,
        ?EmailTransactionProcessor $processor = null,
    ): void {
        $ingestionService ??= app(EmailIngestionService::class);
        $processor ??= app(EmailTransactionProcessor::class);
        $syncRun = SyncRun::query()->with('connectedAccount')->find($this->syncRunId);
        if (! $syncRun instanceof SyncRun || $syncRun->connectedAccount === null) {
            return;
        }

        if ($syncRun->status === SyncRunStatus::Completed) {
            return;
        }

        $lock = Cache::lock('email-sync-owner-'.$syncRun->connectedAccount->user_id, 3600);
        if (! $lock->get()) {
            $syncRun->forceFill(['status' => SyncRunStatus::Failed, 'finished_at' => now(), 'error_code' => 'SYNC_BUSY', 'error_message' => 'Sinkronisasi lain masih berjalan. Coba lagi setelah selesai.'])->save();

            return;
        }

        $syncRun->forceFill([
            'status' => SyncRunStatus::Running,
            'started_at' => now(),
        ])->save();

        try {
            $account = $syncRun->connectedAccount;
            if ($this->lookbackDays !== null) {
                SourceMessage::query()->where('connected_account_id', $account->id)
                    ->where('processing_status', SourceMessageStatus::Failed)
                    ->update(['processing_status' => SourceMessageStatus::Queued]);
            }
            $accessToken = $tokenManager->ensureValidAccessToken($account);
            $stats = $ingestionService->syncAccount($account, $syncRun, $accessToken, $this->lookbackDays);
            $processor->processQueuedForAccount($account);

            $account->forceFill(['last_synced_at' => now()])->save();

            $skippedCount = max(0, $stats['scanned'] - $stats['processed']);
            $failedCount = SourceMessage::query()
                ->where('connected_account_id', $account->id)
                ->where('processing_status', SourceMessageStatus::Failed)
                ->count();
            $queuedCount = SourceMessage::query()
                ->where('connected_account_id', $account->id)
                ->where('processing_status', SourceMessageStatus::Queued)
                ->count();
            $needsReviewCount = ReconciliationMatch::query()
                ->where('user_id', $account->user_id)
                ->where('status', ReconciliationMatchStatus::NeedsReview)
                ->count();

            $notes = [];
            if ($stats['has_more']) {
                $notes[] = $this->lookbackDays === null
                    ? 'masih ada halaman; sinkronisasi berikutnya akan melanjutkan'
                    : 'masih ada halaman; ulangi scan dengan rentang yang sama untuk melanjutkan';
            }
            if ($skippedCount > 0) {
                $notes[] = "{$skippedCount} terfilter/sudah ada";
            }
            if ($failedCount > 0) {
                $notes[] = "{$failedCount} gagal diproses";
            }
            if ($queuedCount > 0) {
                $notes[] = "{$queuedCount} masih antre";
            }
            if ($needsReviewCount > 0) {
                $notes[] = "{$needsReviewCount} perlu ditinjau";
            }

            $syncRun->forceFill([
                'status' => SyncRunStatus::Completed,
                'items_scanned' => $stats['scanned'],
                'items_processed' => $stats['processed'],
                'error_code' => $failedCount > 0 ? 'PROCESSING_FAILED' : null,
                'error_message' => $notes !== [] ? mb_substr(implode(' · ', $notes), 0, 1000) : null,
                'finished_at' => now(),
            ])->save();
        } catch (Throwable $e) {
            $syncRun->forceFill([
                'status' => SyncRunStatus::Failed,
                'finished_at' => now(),
                'error_code' => 'SYNC_FAILED',
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
            ])->save();
        } finally {
            $lock->release();
        }
    }
}

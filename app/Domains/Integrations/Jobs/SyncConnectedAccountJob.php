<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Jobs;

use App\Domains\Ingestion\Services\EmailIngestionService;
use App\Domains\Ingestion\Services\EmailTransactionProcessor;
use App\Domains\Integrations\Enums\SyncRunStatus;
use App\Domains\Integrations\Models\SyncRun;
use App\Domains\Integrations\Services\OAuthTokenManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

final class SyncConnectedAccountJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly int $syncRunId,
    ) {}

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

        $syncRun->forceFill([
            'status' => SyncRunStatus::Running,
            'started_at' => now(),
        ])->save();

        try {
            $account = $syncRun->connectedAccount;
            $accessToken = $tokenManager->ensureValidAccessToken($account);
            $stats = $ingestionService->syncAccount($account, $syncRun, $accessToken);
            $processor->processQueuedForAccount($account);

            $account->forceFill(['last_synced_at' => now()])->save();

            $syncRun->forceFill([
                'status' => SyncRunStatus::Completed,
                'items_scanned' => $stats['scanned'],
                'items_processed' => $stats['processed'],
                'finished_at' => now(),
            ])->save();
        } catch (Throwable $e) {
            $syncRun->forceFill([
                'status' => SyncRunStatus::Failed,
                'finished_at' => now(),
                'error_code' => 'SYNC_FAILED',
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
            ])->save();
        }
    }
}

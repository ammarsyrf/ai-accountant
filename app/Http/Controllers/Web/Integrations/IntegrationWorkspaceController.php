<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Integrations;

use App\Domains\Identity\Enums\UserRole;
use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Ingestion\Enums\SourceMessageStatus;
use App\Domains\Ingestion\Models\SenderRegistry;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Ingestion\Services\EmailIngestionService;
use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\SyncRunStatus;
use App\Domains\Integrations\Jobs\SyncConnectedAccountJob;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Models\SyncCursor;
use App\Domains\Integrations\Models\SyncRun;
use App\Domains\Integrations\Services\IntegrationService;
use App\Domains\Reconciliation\Enums\ReconciliationMatchStatus;
use App\Domains\Reconciliation\Models\ReconciliationMatch;
use App\Domains\Transactions\Models\Transaction;
use App\Http\Controllers\Controller;
use App\Http\Resources\Integrations\ConnectedAccountResource;
use App\Http\Resources\Integrations\SyncRunResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class IntegrationWorkspaceController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $accounts = ConnectedAccount::query()
            ->forOwner($user)
            ->orderBy('provider')
            ->orderBy('display_name')
            ->get();

        $accountIds = $accounts->pluck('id')->all();
        $recentRuns = $accountIds === []
            ? collect()
            : SyncRun::query()->whereIn('connected_account_id', $accountIds)->latest('id')->limit(15)->get();

        $needsReviewCount = ReconciliationMatch::query()
            ->where('user_id', $user->id)
            ->where('status', ReconciliationMatchStatus::NeedsReview)
            ->count();
        $totalTransactions = Transaction::query()
            ->forOwner($user)
            ->count();

        $accountDiagnostics = [];
        foreach ($accountIds as $accountId) {
            $statusCounts = SourceMessage::query()
                ->where('connected_account_id', $accountId)
                ->selectRaw('processing_status, COUNT(*) as total')
                ->groupBy('processing_status')
                ->pluck('total', 'processing_status');

            $accountDiagnostics[$accountId] = [
                'messages_processed' => (int) ($statusCounts[SourceMessageStatus::Processed->value] ?? 0),
                'messages_queued' => (int) ($statusCounts[SourceMessageStatus::Queued->value] ?? 0),
                'messages_failed' => (int) ($statusCounts[SourceMessageStatus::Failed->value] ?? 0),
                'needs_review' => $needsReviewCount,
                'total_transactions' => $totalTransactions,
            ];
        }

        $canManageProviders = $this->canManageProviders($user);
        $senderProviders = $canManageProviders
            ? SenderRegistry::query()
                ->orderByRaw("CASE trust_status WHEN 'suspicious' THEN 0 WHEN 'discovered' THEN 1 WHEN 'verified' THEN 2 WHEN 'rejected' THEN 3 ELSE 4 END")
                ->orderByDesc('updated_at')
                ->get(['id', 'slug', 'name', 'kind', 'from_patterns', 'trust_status', 'is_active', 'trust_verified_at', 'trust_notes'])
                ->map(static fn (SenderRegistry $s): array => [
                    'id' => $s->id,
                    'slug' => $s->slug,
                    'name' => $s->name,
                    'kind' => $s->kind,
                    'from_patterns' => $s->from_patterns ?? [],
                    'trust_status' => $s->trust_status,
                    'is_active' => $s->is_active,
                    'trust_verified_at' => $s->trust_verified_at?->toIso8601String(),
                    'trust_notes' => $s->trust_notes,
                ])
                ->all()
            : [];

        return Inertia::render('Integrations/Index', [
            'integrations' => ConnectedAccountResource::collection($accounts)->resolve($request),
            'recentSyncRuns' => SyncRunResource::collection($recentRuns)->resolve($request),
            'accountDiagnostics' => $accountDiagnostics,
            'providersConfigured' => [
                'gmail' => (string) config('services.gmail.client_id') !== '',
                'outlook' => (string) config('services.outlook.client_id') !== '',
            ],
            'canManageProviders' => $canManageProviders,
            'senderProviders' => $senderProviders,
        ]);
    }

    public function sync(
        Request $request,
        ConnectedAccount $connectedAccount,
        IntegrationService $service,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $connectedAccount);

        if ($connectedAccount->status !== ConnectionStatus::Active) {
            return back()->with('status', "Akun {$connectedAccount->display_name} belum aktif.");
        }

        $isFullRescan = $request->boolean('full_rescan');
        if ($isFullRescan) {
            SyncCursor::query()
                ->where('connected_account_id', $connectedAccount->id)
                ->where('cursor_key', EmailIngestionService::CURSOR_KEY)
                ->delete();

            SourceMessage::query()
                ->where('connected_account_id', $connectedAccount->id)
                ->where('processing_status', SourceMessageStatus::Failed)
                ->update(['processing_status' => SourceMessageStatus::Queued]);
        }

        $correlationId = $request->attributes->get('correlation_id');
        $syncRun = SyncRun::query()->create([
            'connected_account_id' => $connectedAccount->id,
            'status' => SyncRunStatus::Queued,
            'correlation_id' => is_string($correlationId) ? $correlationId : null,
        ]);

        // Run inline so manual sync finishes immediately on shared hosting without waiting for cron queue:work.
        SyncConnectedAccountJob::dispatchSync($syncRun->id);
        $syncRun->refresh();

        if ($syncRun->status !== SyncRunStatus::Completed) {
            return back()->withErrors([
                'integration' => "Sinkronisasi {$connectedAccount->display_name} gagal: ".($syncRun->error_message ?? 'periksa log.'),
            ]);
        }

        $label = $isFullRescan ? 'Scan ulang 90 hari' : 'Sinkronisasi';
        $detail = $syncRun->error_message ? " ({$syncRun->error_message})" : '';
        $message = $syncRun->items_processed > 0
            ? "{$label} {$connectedAccount->display_name} berhasil: {$syncRun->items_scanned} dipindai, {$syncRun->items_processed} email baru diproses.{$detail}"
            : "{$label} {$connectedAccount->display_name} selesai: {$syncRun->items_scanned} dipindai, 0 email baru.{$detail}";

        return back()->with('status', $message);
    }

    public function disconnect(
        Request $request,
        ConnectedAccount $connectedAccount,
        IntegrationService $service,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $connectedAccount);

        $service->disconnect($user, $connectedAccount, $request);

        return back()->with('status', "Disconnected {$connectedAccount->display_name}.");
    }

    public function trustSender(
        Request $request,
        SenderRegistry $senderRegistry,
        AuditLogger $audit,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->canManageProviders($user), 403);

        $notes = $request->string('notes')->trim()->limit(500, '')->toString();

        try {
            $senderRegistry->markTrusted($user, $notes !== '' ? $notes : 'Disetujui melalui halaman Integrasi.');
        } catch (\DomainException $e) {
            return back()->withErrors(['integration' => $e->getMessage()]);
        }

        $audit->record(
            action: 'sender_registry.trusted',
            actor: $user,
            auditable: $senderRegistry,
            newValues: ['trust_status' => SenderRegistry::TRUST_TRUSTED, 'slug' => $senderRegistry->slug],
            request: $request,
        );

        return back()->with('status', "Provider {$senderRegistry->name} disetujui (Trusted).");
    }

    public function rejectSender(
        Request $request,
        SenderRegistry $senderRegistry,
        AuditLogger $audit,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->canManageProviders($user), 403);

        $notes = $request->string('notes')->trim()->limit(500, '')->toString();
        $senderRegistry->markRejected($user, $notes !== '' ? $notes : 'Ditolak melalui halaman Integrasi.');

        $audit->record(
            action: 'sender_registry.rejected',
            actor: $user,
            auditable: $senderRegistry,
            newValues: ['trust_status' => SenderRegistry::TRUST_REJECTED, 'slug' => $senderRegistry->slug],
            request: $request,
        );

        return back()->with('status', "Provider {$senderRegistry->name} ditolak.");
    }

    private function canManageProviders(User $user): bool
    {
        return in_array($user->role, [UserRole::Superadmin, UserRole::Admin], true);
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Inertia;

use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\SyncRunStatus;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Models\SyncRun;
use App\Models\User;

/**
 * Small summary of the email pipeline's health, shared with every page so the
 * shell can warn about a broken connection (PRD FR-05) or a stalled sync.
 */
final class EmailHealth
{
    /**
     * @return array{
     *     connected: int,
     *     needs_reauth: int,
     *     never_synced: int,
     *     failed_syncs: int,
     *     last_synced_at: ?string,
     * }
     */
    public static function for(?User $owner): array
    {
        if (! $owner instanceof User) {
            return self::empty();
        }

        $accounts = ConnectedAccount::query()
            ->forOwner($owner)
            ->where('status', '!=', ConnectionStatus::Disconnected->value)
            ->get();

        $lastSynced = $accounts
            ->pluck('last_synced_at')
            ->filter()
            ->sortDesc()
            ->first();

        $lastFinishedIds = SyncRun::query()
            ->whereIn('connected_account_id', $accounts->pluck('id'))
            ->whereIn('status', [SyncRunStatus::Completed->value, SyncRunStatus::Failed->value])
            ->where(static fn ($query) => $query
                ->whereNull('error_code')
                ->orWhere('error_code', '!=', 'SYNC_BUSY'))
            ->selectRaw('MAX(id)')
            ->groupBy('connected_account_id');
        $failedSyncs = SyncRun::query()->whereIn('id', $lastFinishedIds)
            ->where('status', SyncRunStatus::Failed->value)->count();

        return [
            'connected' => $accounts->count(),
            'failed_syncs' => $failedSyncs,
            'needs_reauth' => $accounts
                ->where('status', ConnectionStatus::ReauthRequired)
                ->count(),
            'never_synced' => $accounts
                ->where('status', ConnectionStatus::Active)
                ->filter(fn (ConnectedAccount $a): bool => $a->last_synced_at === null)
                ->count(),
            'last_synced_at' => $lastSynced?->toIso8601String(),
        ];
    }

    /**
     * @return array{connected: int, needs_reauth: int, never_synced: int, failed_syncs: int, last_synced_at: null}
     */
    private static function empty(): array
    {
        return [
            'connected' => 0,
            'failed_syncs' => 0,
            'needs_reauth' => 0,
            'never_synced' => 0,
            'last_synced_at' => null,
        ];
    }
}

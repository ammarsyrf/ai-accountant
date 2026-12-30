<?php

declare(strict_types=1);

use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Models\SyncRun;
use App\Models\User;
use App\Support\Inertia\EmailHealth;

it('reports the latest finished sync failure per connected account without exposing another owner', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $account = ConnectedAccount::query()->create(['user_id' => $owner->id, 'provider' => 'gmail', 'display_name' => 'Test', 'status' => 'active']);
    $otherAccount = ConnectedAccount::query()->create(['user_id' => $other->id, 'provider' => 'gmail', 'display_name' => 'Other', 'status' => 'active']);
    SyncRun::query()->create(['connected_account_id' => $account->id, 'status' => 'completed']);
    SyncRun::query()->create(['connected_account_id' => $account->id, 'status' => 'failed']);
    SyncRun::query()->create(['connected_account_id' => $account->id, 'status' => 'queued']);
    SyncRun::query()->create(['connected_account_id' => $otherAccount->id, 'status' => 'failed']);

    expect(EmailHealth::for($owner)['failed_syncs'])->toBe(1);
    SyncRun::query()->create(['connected_account_id' => $account->id, 'status' => 'completed']);
    expect(EmailHealth::for($owner)['failed_syncs'])->toBe(0);
});

it('ignores SYNC_BUSY lock-contention runs when reporting failed sync health', function (): void {
    $owner = User::factory()->create();
    $account = ConnectedAccount::query()->create(['user_id' => $owner->id, 'provider' => 'gmail', 'display_name' => 'Test', 'status' => 'active']);
    SyncRun::query()->create(['connected_account_id' => $account->id, 'status' => 'completed']);
    SyncRun::query()->create(['connected_account_id' => $account->id, 'status' => 'failed', 'error_code' => 'SYNC_BUSY']);

    expect(EmailHealth::for($owner)['failed_syncs'])->toBe(0);
});

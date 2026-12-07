<?php

declare(strict_types=1);

use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Enums\SyncRunStatus;
use App\Domains\Integrations\Jobs\SyncConnectedAccountJob;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Models\SyncRun;
use App\Domains\Integrations\Services\OAuthTokenManager;
use App\Models\User;
use App\Support\Security\EncryptedCredential;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

it('refreshes expired access tokens and isolates connector failures', function (): void {
    config([
        'services.gmail.client_id' => 'google-client-id',
        'services.gmail.client_secret' => 'google-secret',
    ]);

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::sequence()
            ->push(['access_token' => 'new-access-token', 'expires_in' => 3600], 200)
            ->push(['error' => 'invalid_grant'], 400),
    ]);

    $owner = User::factory()->create();

    $goodAccount = ConnectedAccount::query()->create([
        'user_id' => $owner->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Good Gmail',
        'email_address' => 'good@gmail.com',
        'provider_account_id' => 'sub-good',
        'access_token_encrypted' => EncryptedCredential::fromPlaintext('expired-access')->ciphertext(),
        'refresh_token_encrypted' => EncryptedCredential::fromPlaintext('valid-refresh')->ciphertext(),
        'token_expires_at' => now()->utc()->subMinutes(5),
        'status' => ConnectionStatus::Active,
    ]);

    $badAccount = ConnectedAccount::query()->create([
        'user_id' => $owner->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Revoked Gmail',
        'email_address' => 'bad@gmail.com',
        'provider_account_id' => 'sub-bad',
        'access_token_encrypted' => EncryptedCredential::fromPlaintext('expired-access-2')->ciphertext(),
        'refresh_token_encrypted' => EncryptedCredential::fromPlaintext('revoked-refresh')->ciphertext(),
        'token_expires_at' => now()->utc()->subMinutes(5),
        'status' => ConnectionStatus::Active,
    ]);

    // Good account refreshes cleanly
    $token = app(OAuthTokenManager::class)->ensureValidAccessToken($goodAccount);
    expect($token)->toBe('new-access-token')
        ->and($goodAccount->fresh()->status)->toBe(ConnectionStatus::Active);

    // Bad account fails refresh -> marked reauth_required without affecting goodAccount
    $badRun = SyncRun::query()->create([
        'connected_account_id' => $badAccount->id,
        'status' => SyncRunStatus::Queued,
    ]);

    (new SyncConnectedAccountJob($badRun->id))->handle(app(OAuthTokenManager::class));

    expect($badAccount->fresh()->status)->toBe(ConnectionStatus::ReauthRequired)
        ->and($badRun->fresh()->status)->toBe(SyncRunStatus::Failed)
        ->and($goodAccount->fresh()->status)->toBe(ConnectionStatus::Active);
});

it('queues sync job and returns 202 accepted', function (): void {
    Queue::fake();

    $owner = User::factory()->create();
    $account = ConnectedAccount::query()->create([
        'user_id' => $owner->id,
        'provider' => IntegrationProvider::Outlook,
        'display_name' => 'Outlook',
        'email_address' => 'owner@outlook.com',
        'provider_account_id' => 'ms-1',
        'access_token_encrypted' => EncryptedCredential::fromPlaintext('tok')->ciphertext(),
        'status' => ConnectionStatus::Active,
    ]);

    $this->actingAs($owner)
        ->postJson("/api/v1/integrations/{$account->id}/sync")
        ->assertStatus(202)
        ->assertJsonPath('data.sync_run.status', 'queued');

    Queue::assertPushed(SyncConnectedAccountJob::class);
});

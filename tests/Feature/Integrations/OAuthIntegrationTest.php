<?php

declare(strict_types=1);

use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Models\User;
use App\Support\Security\EncryptedCredential;
use Illuminate\Support\Facades\Http;

it('connects multiple Gmail and Outlook accounts independently with OAuth state validation and encrypted tokens', function (): void {
    config([
        'services.gmail.client_id' => 'google-client-id',
        'services.gmail.client_secret' => 'google-secret',
        'services.gmail.redirect' => 'http://localhost:8000/api/v1/integrations/oauth/gmail/callback',
        'services.outlook.client_id' => 'ms-client-id',
        'services.outlook.client_secret' => 'ms-secret',
        'services.outlook.tenant' => 'common',
        'services.outlook.redirect' => 'http://localhost:8000/api/v1/integrations/oauth/outlook/callback',
    ]);

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'gmail-access-1',
            'refresh_token' => 'gmail-refresh-1',
            'expires_in' => 3600,
            'scope' => 'openid email profile https://www.googleapis.com/auth/gmail.readonly',
        ], 200),
        'https://www.googleapis.com/oauth2/v3/userinfo' => Http::sequence()
            ->push(['sub' => 'g-sub-1', 'email' => 'one@gmail.com', 'name' => 'Gmail One'], 200)
            ->push(['sub' => 'g-sub-2', 'email' => 'two@gmail.com', 'name' => 'Gmail Two'], 200),
        'https://login.microsoftonline.com/common/oauth2/v2.0/token' => Http::response([
            'access_token' => 'ms-access-1',
            'refresh_token' => 'ms-refresh-1',
            'expires_in' => 3600,
            'scope' => 'offline_access User.Read Mail.Read',
        ], 200),
        'https://graph.microsoft.com/v1.0/me' => Http::response([
            'id' => 'ms-id-1',
            'mail' => 'owner@outlook.com',
            'displayName' => 'Outlook Owner',
        ], 200),
        'https://oauth2.googleapis.com/revoke' => Http::response([], 200),
    ]);

    $owner = User::factory()->create();

    // Connect Gmail #1
    $connect1 = $this->actingAs($owner)->getJson('/api/v1/integrations/gmail/connect')->assertOk();
    parse_str((string) parse_url($connect1->json('data.authorization_url'), PHP_URL_QUERY), $q1);

    $cb1 = $this->actingAs($owner)->getJson("/api/v1/integrations/oauth/gmail/callback?code=c1&state={$q1['state']}")
        ->assertOk()
        ->assertJsonPath('data.integration.email_address', 'one@gmail.com');

    expect($cb1->json('data.integration'))->not->toHaveKeys(['access_token_encrypted', 'refresh_token_encrypted']);

    // Connect Gmail #2
    $connect2 = $this->actingAs($owner)->getJson('/api/v1/integrations/gmail/connect')->assertOk();
    parse_str((string) parse_url($connect2->json('data.authorization_url'), PHP_URL_QUERY), $q2);
    $this->actingAs($owner)->getJson("/api/v1/integrations/oauth/gmail/callback?code=c2&state={$q2['state']}")
        ->assertOk()
        ->assertJsonPath('data.integration.email_address', 'two@gmail.com');

    // Connect Outlook #1
    $connect3 = $this->actingAs($owner)->getJson('/api/v1/integrations/outlook/connect')->assertOk();
    parse_str((string) parse_url($connect3->json('data.authorization_url'), PHP_URL_QUERY), $q3);
    $this->actingAs($owner)->getJson("/api/v1/integrations/oauth/outlook/callback?code=c3&state={$q3['state']}")
        ->assertOk()
        ->assertJsonPath('data.integration.email_address', 'owner@outlook.com');

    expect(ConnectedAccount::query()->forOwner($owner)->count())->toBe(3);

    // Verify encrypted tokens stored at rest
    $gmail1 = ConnectedAccount::query()->where('email_address', 'one@gmail.com')->firstOrFail();
    expect($gmail1->access_token_encrypted)->not->toBe('gmail-access-1')
        ->and(EncryptedCredential::fromCiphertext($gmail1->access_token_encrypted)->reveal())->toBe('gmail-access-1');

    // Disconnect Gmail #1; Gmail #2 and Outlook #1 remain active
    $this->actingAs($owner)->postJson("/api/v1/integrations/{$gmail1->id}/disconnect")
        ->assertOk()
        ->assertJsonPath('data.integration.status', 'disconnected');

    expect($gmail1->fresh()->access_token_encrypted)->toBeNull()
        ->and(ConnectedAccount::query()->where('email_address', 'two@gmail.com')->firstOrFail()->status)->toBe(ConnectionStatus::Active)
        ->and(ConnectedAccount::query()->where('email_address', 'owner@outlook.com')->firstOrFail()->status)->toBe(ConnectionStatus::Active);
});

it('rejects invalid or missing OAuth state on callback', function (): void {
    $owner = User::factory()->create();

    $this->actingAs($owner)
        ->getJson('/api/v1/integrations/oauth/gmail/callback?code=abc&state=tampered-state')
        ->assertStatus(422);
});

it('recovers OAuth callback via owner-bound cache state when session is lost and blocks replay or cross-owner reuse', function (): void {
    config([
        'services.gmail.client_id' => 'g-client',
        'services.gmail.client_secret' => 'g-secret',
        'services.gmail.redirect' => 'http://localhost:8000/api/v1/integrations/oauth/gmail/callback',
    ]);

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'ya29.cached',
            'refresh_token' => '1//cached',
            'expires_in' => 3600,
            'scope' => 'https://www.googleapis.com/auth/gmail.readonly',
        ], 200),
        'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
            'sub' => 'g-sub-cached',
            'email' => 'cached@gmail.com',
            'name' => 'Cached Gmail',
        ], 200),
    ]);

    $owner = User::factory()->create();
    $other = User::factory()->create();

    $connect = $this->actingAs($owner)->getJson('/api/v1/integrations/gmail/connect')->assertOk();
    parse_str((string) parse_url($connect->json('data.authorization_url'), PHP_URL_QUERY), $query);
    $state = (string) $query['state'];

    // Simulate lost/reset session cookie on redirect back.
    session()->flush();

    $this->actingAs($owner)
        ->getJson("/api/v1/integrations/oauth/gmail/callback?code=c-ok&state={$state}")
        ->assertOk()
        ->assertJsonPath('data.integration.email_address', 'cached@gmail.com');

    // Replay of the same state is rejected.
    $this->actingAs($owner)
        ->getJson("/api/v1/integrations/oauth/gmail/callback?code=c-ok&state={$state}")
        ->assertStatus(422);

    // Cross-owner user cannot redeem owner's cached state.
    $connect2 = $this->actingAs($owner)->getJson('/api/v1/integrations/gmail/connect')->assertOk();
    parse_str((string) parse_url($connect2->json('data.authorization_url'), PHP_URL_QUERY), $query2);
    session()->flush();

    $this->actingAs($other)
        ->getJson("/api/v1/integrations/oauth/gmail/callback?code=c-bad&state={$query2['state']}")
        ->assertStatus(422);
});

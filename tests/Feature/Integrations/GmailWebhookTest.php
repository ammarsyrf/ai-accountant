<?php

declare(strict_types=1);

use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Jobs\SyncConnectedAccountJob;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Support\Facades\Bus;

it('fails closed when webhook token is missing or invalid', function (): void {
    config()->set('services.gmail.pubsub_webhook_token', null);
    $this->postJson('/api/v1/integrations/gmail/webhook', [])->assertStatus(503);

    config()->set('services.gmail.pubsub_webhook_token', 'secret-token');
    $this->postJson('/api/v1/integrations/gmail/webhook?token=wrong', [])->assertStatus(403);
});

it('processes sync immediately for matching active gmail accounts and ignores others', function (): void {
    Bus::fake([SyncConnectedAccountJob::class]);
    config()->set('services.gmail.pubsub_webhook_token', 'secret-token');

    $user = User::factory()->create();
    ConnectedAccount::query()->create([
        'user_id' => $user->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Owner Gmail',
        'email_address' => 'owner@example.test',
        'status' => ConnectionStatus::Active,
    ]);

    $matching = base64_encode((string) json_encode([
        'emailAddress' => 'owner@example.test',
        'historyId' => '12345',
    ]));

    $this->postJson('/api/v1/integrations/gmail/webhook?token=secret-token', [
        'message' => ['data' => $matching],
    ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('processed', 1);

    Bus::assertDispatchedSync(SyncConnectedAccountJob::class, 1);

    $unknown = base64_encode((string) json_encode([
        'emailAddress' => 'other@example.test',
        'historyId' => '99999',
    ]));

    $this->postJson('/api/v1/integrations/gmail/webhook?token=secret-token', [
        'message' => ['data' => $unknown],
    ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('processed', 0);

    Bus::assertDispatchedSync(SyncConnectedAccountJob::class, 1);
});

<?php

declare(strict_types=1);

use App\Domains\Ingestion\Enums\IngestionEventStatus;
use App\Domains\Ingestion\Enums\SourceMessageStatus;
use App\Domains\Ingestion\Models\IngestionEvent;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Models\User;
use App\Support\Security\EncryptedCredential;

it('lists only owner source messages and ingestion events via api and web', function (): void {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    $ownerAccount = ConnectedAccount::query()->create([
        'user_id' => $owner->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Owner Gmail',
        'email_address' => 'owner@gmail.com',
        'provider_account_id' => 'owner-sub',
        'access_token_encrypted' => EncryptedCredential::fromPlaintext('tok-1')->ciphertext(),
        'status' => ConnectionStatus::Active,
    ]);

    $intruderAccount = ConnectedAccount::query()->create([
        'user_id' => $intruder->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Intruder Gmail',
        'email_address' => 'intruder@gmail.com',
        'provider_account_id' => 'intruder-sub',
        'access_token_encrypted' => EncryptedCredential::fromPlaintext('tok-2')->ciphertext(),
        'status' => ConnectionStatus::Active,
    ]);

    $ownerMessage = SourceMessage::query()->create([
        'connected_account_id' => $ownerAccount->id,
        'external_message_id' => 'owner-msg-1',
        'sender' => 'billing@bca.co.id',
        'subject' => 'Mutasi Rekening BCA',
        'received_at' => now()->utc(),
        'snippet' => 'Transfer keluar Rp 500.000',
        'payload_hash' => hash('sha256', 'owner-msg-1'),
        'processing_status' => SourceMessageStatus::Queued,
    ]);

    $intruderMessage = SourceMessage::query()->create([
        'connected_account_id' => $intruderAccount->id,
        'external_message_id' => 'intruder-msg-1',
        'sender' => 'billing@mandiri.co.id',
        'subject' => 'Secret Intruder Invoice',
        'received_at' => now()->utc(),
        'snippet' => 'Secret',
        'payload_hash' => hash('sha256', 'intruder-msg-1'),
        'processing_status' => SourceMessageStatus::Queued,
    ]);

    IngestionEvent::query()->create([
        'user_id' => $owner->id,
        'connected_account_id' => $ownerAccount->id,
        'source_message_id' => $ownerMessage->id,
        'idempotency_key' => hash('sha256', 'email:owner:1'),
        'event_type' => 'email.ingested',
        'status' => IngestionEventStatus::Recorded,
        'processed_at' => now()->utc(),
    ]);

    IngestionEvent::query()->create([
        'user_id' => $intruder->id,
        'connected_account_id' => $intruderAccount->id,
        'source_message_id' => $intruderMessage->id,
        'idempotency_key' => hash('sha256', 'email:intruder:1'),
        'event_type' => 'email.ingested',
        'status' => IngestionEventStatus::Recorded,
        'processed_at' => now()->utc(),
    ]);

    $this->getJson('/api/v1/ingestion/messages')->assertUnauthorized();

    $this->actingAs($owner)
        ->getJson('/api/v1/ingestion/messages')
        ->assertOk()
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.external_message_id', 'owner-msg-1');

    $this->actingAs($owner)
        ->getJson('/api/v1/ingestion/events')
        ->assertOk()
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.source_message_id', $ownerMessage->id);

    $this->actingAs($owner)
        ->get('/ingestion')
        ->assertOk()
        ->assertSee('Mutasi Rekening BCA')
        ->assertDontSee('Secret Intruder Invoice');
});

<?php

declare(strict_types=1);

use App\Domains\Ingestion\Models\IngestionEvent;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Enums\SyncRunStatus;
use App\Domains\Integrations\Jobs\SyncConnectedAccountJob;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Models\SyncCursor;
use App\Domains\Integrations\Models\SyncRun;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use App\Support\Security\EncryptedCredential;
use Illuminate\Support\Facades\Http;

it('syncs gmail messages incrementally with cursor, filters noise, and stays idempotent', function (): void {
    $owner = User::factory()->create();

    $gmailAccount = ConnectedAccount::query()->create([
        'user_id' => $owner->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Finance Gmail',
        'email_address' => 'finance@gmail.com',
        'provider_account_id' => 'gmail-sub-1',
        'access_token_encrypted' => EncryptedCredential::fromPlaintext('valid-gmail-token')->ciphertext(),
        'token_expires_at' => now()->utc()->addHour(),
        'status' => ConnectionStatus::Active,
    ]);

    Http::fake([
        'https://gmail.googleapis.com/gmail/v1/users/me/messages?maxResults=50' => Http::response([
            'messages' => [
                ['id' => 'gm-1'],
                ['id' => 'gm-noise'],
            ],
            'nextPageToken' => 'page-2-token',
        ], 200),
        'https://gmail.googleapis.com/gmail/v1/users/me/messages?maxResults=50&pageToken=page-2-token' => Http::response([
            'messages' => [
                ['id' => 'gm-2'],
            ],
        ], 200),
        'https://gmail.googleapis.com/gmail/v1/users/me/messages/gm-1*' => Http::response([
            'id' => 'gm-1',
            'threadId' => 'thr-1',
            'internalDate' => '1765000000000',
            'snippet' => 'Transfer berhasil Rp 150.000 ke Merchant X',
            'payload' => [
                'headers' => [
                    ['name' => 'From', 'value' => 'notifikasi@bca.co.id'],
                    ['name' => 'Subject', 'value' => 'Bukti Transfer BCA'],
                ],
                'parts' => [
                    [
                        'filename' => 'receipt.pdf',
                        'mimeType' => 'application/pdf',
                        'body' => ['attachmentId' => 'att-1', 'size' => 12345],
                    ],
                ],
            ],
        ], 200),
        'https://gmail.googleapis.com/gmail/v1/users/me/messages/gm-noise*' => Http::response([
            'id' => 'gm-noise',
            'threadId' => 'thr-noise',
            'internalDate' => '1765000100000',
            'snippet' => 'Check out this week tech meetup!',
            'payload' => [
                'headers' => [
                    ['name' => 'From', 'value' => 'newsletter@example.com'],
                    ['name' => 'Subject', 'value' => 'Weekly Community Digest'],
                ],
            ],
        ], 200),
        'https://gmail.googleapis.com/gmail/v1/users/me/messages/gm-2*' => Http::response([
            'id' => 'gm-2',
            'threadId' => 'thr-2',
            'internalDate' => '1765000200000',
            'snippet' => 'Your monthly invoice #INV-99 is ready',
            'payload' => [
                'headers' => [
                    ['name' => 'From', 'value' => 'billing@stripe.com'],
                    ['name' => 'Subject', 'value' => 'Invoice #INV-99'],
                ],
            ],
        ], 200),
        // Second sync resumes from saved after_timestamp cursor and re-encounters gm-2
        'https://gmail.googleapis.com/gmail/v1/users/me/messages?maxResults=50&q=after%3A1765000200' => Http::response([
            'messages' => [
                ['id' => 'gm-2'],
            ],
        ], 200),
    ]);

    $firstRun = SyncRun::query()->create([
        'connected_account_id' => $gmailAccount->id,
        'status' => SyncRunStatus::Queued,
    ]);

    SyncConnectedAccountJob::dispatchSync($firstRun->id);

    $firstRun->refresh();
    expect($firstRun->status)->toBe(SyncRunStatus::Completed)
        ->and($firstRun->items_scanned)->toBe(3)
        ->and($firstRun->items_processed)->toBe(2);

    expect(SourceMessage::query()->count())->toBe(2)
        ->and(IngestionEvent::query()->count())->toBe(2);

    $gm1 = SourceMessage::query()->where('external_message_id', 'gm-1')->firstOrFail();
    expect($gm1->has_attachments)->toBeTrue()
        ->and($gm1->attachment_metadata[0]['filename'])->toBe('receipt.pdf');

    expect(Transaction::query()->where('user_id', $owner->id)->where('amount', '150000.00')->exists())->toBeTrue();

    $cursor = SyncCursor::query()
        ->where('connected_account_id', $gmailAccount->id)
        ->where('cursor_key', 'email_sync')
        ->first();
    expect($cursor)->not->toBeNull()
        ->and($cursor->cursor_value)->toContain('1765000200');

    // Second sync: re-encountering gm-2 must be strictly idempotent
    $secondRun = SyncRun::query()->create([
        'connected_account_id' => $gmailAccount->id,
        'status' => SyncRunStatus::Queued,
    ]);

    SyncConnectedAccountJob::dispatchSync($secondRun->id);

    $secondRun->refresh();
    expect($secondRun->status)->toBe(SyncRunStatus::Completed)
        ->and($secondRun->items_scanned)->toBe(1)
        ->and($secondRun->items_processed)->toBe(0)
        ->and(SourceMessage::query()->count())->toBe(2)
        ->and(IngestionEvent::query()->count())->toBe(2);
});

it('syncs outlook delta messages and isolates connector failures per account', function (): void {
    $owner = User::factory()->create();

    $outlookAccount = ConnectedAccount::query()->create([
        'user_id' => $owner->id,
        'provider' => IntegrationProvider::Outlook,
        'display_name' => 'Work Outlook',
        'email_address' => 'work@outlook.com',
        'provider_account_id' => 'ms-sub-1',
        'access_token_encrypted' => EncryptedCredential::fromPlaintext('valid-ms-token')->ciphertext(),
        'token_expires_at' => now()->utc()->addHour(),
        'status' => ConnectionStatus::Active,
    ]);

    $failingGmail = ConnectedAccount::query()->create([
        'user_id' => $owner->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Broken Gmail',
        'email_address' => 'broken@gmail.com',
        'provider_account_id' => 'gm-broken',
        'access_token_encrypted' => EncryptedCredential::fromPlaintext('valid-gmail-token-2')->ciphertext(),
        'token_expires_at' => now()->utc()->addHour(),
        'status' => ConnectionStatus::Active,
    ]);

    Http::fake([
        'https://graph.microsoft.com/v1.0/me/messages/delta*' => Http::response([
            'value' => [
                [
                    'id' => 'ms-msg-1',
                    'conversationId' => 'conv-1',
                    'from' => ['emailAddress' => ['address' => 'no-reply@gopay.co.id']],
                    'subject' => 'Pembayaran GoPay berhasil',
                    'receivedDateTime' => '2026-12-07T08:00:00Z',
                    'bodyPreview' => 'Rp 45.000 dibayarkan',
                    'hasAttachments' => false,
                ],
            ],
            '@odata.deltaLink' => 'https://graph.microsoft.com/v1.0/me/messages/delta?$deltatoken=abc123',
        ], 200),
        'https://gmail.googleapis.com/gmail/v1/users/me/messages*' => Http::response(['error' => 'upstream_error'], 500),
    ]);

    $outlookRun = SyncRun::query()->create([
        'connected_account_id' => $outlookAccount->id,
        'status' => SyncRunStatus::Queued,
    ]);

    $failingRun = SyncRun::query()->create([
        'connected_account_id' => $failingGmail->id,
        'status' => SyncRunStatus::Queued,
    ]);

    SyncConnectedAccountJob::dispatchSync($outlookRun->id);
    SyncConnectedAccountJob::dispatchSync($failingRun->id);

    $outlookRun->refresh();
    $failingRun->refresh();

    expect($outlookRun->status)->toBe(SyncRunStatus::Completed)
        ->and($outlookRun->items_scanned)->toBe(1)
        ->and($outlookRun->items_processed)->toBe(1)
        ->and($failingRun->status)->toBe(SyncRunStatus::Failed)
        ->and($outlookAccount->fresh()->status)->toBe(ConnectionStatus::Active);

    $deltaCursor = SyncCursor::query()
        ->where('connected_account_id', $outlookAccount->id)
        ->where('cursor_key', 'email_sync')
        ->first();

    expect($deltaCursor?->cursor_value)->toBe('https://graph.microsoft.com/v1.0/me/messages/delta?$deltatoken=abc123');
});

<?php

declare(strict_types=1);

use App\Domains\AI\Services\AiExtractionPipelineService;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Integrations\Jobs\SyncConnectedAccountJob;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Models\SyncCursor;
use App\Domains\Integrations\Models\SyncRun;
use App\Domains\Reconciliation\Models\ReconciliationMatch;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use App\Support\Security\EncryptedCredential;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

it('imports a historical Steam receipt once, preserving the main cursor and game details', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 12:00:00', 'UTC'));
    $owner = User::factory()->create();
    $account = ConnectedAccount::query()->create([
        'user_id' => $owner->id, 'provider' => 'gmail', 'display_name' => 'Test Gmail',
        'provider_account_id' => 'steam-test', 'status' => 'active',
        'access_token_encrypted' => EncryptedCredential::fromPlaintext('test-token')->ciphertext(),
        'token_expires_at' => now()->addHour(),
    ]);
    SyncCursor::query()->create(['connected_account_id' => $account->id, 'cursor_key' => 'email_sync', 'cursor_value' => '{"after_timestamp":1800000000}']);
    $body = "Game One\nSubtotal (excl. VAT): Rp 23 198\nVAT at 11%: Rp 2 552\nTotal: Rp 25 750\n\nGame Two Deluxe\nSubtotal (excl. VAT): Rp 32 387\nVAT at 11%: Rp 3 563\nTotal: Rp 35 950\nAccount name: user\nInvoice: 123456789012345\nDate issued: 7 Aug, 2026 @ 9:17pm WIB\nYour total for this transaction: Rp 61 700";
    $messageId = 'steam-message';
    Http::fake(function ($request) use ($body, &$messageId) {
        if (str_contains($request->url(), '/messages/steam-')) {
            return Http::response(['id' => $messageId, 'internalDate' => '1786111200000', 'payload' => [
                'mimeType' => 'text/html', 'headers' => [
                    ['name' => 'From', 'value' => 'Steam Support <noreply@steampowered.com>'],
                    ['name' => 'Subject', 'value' => 'Thank you for your Steam purchase!'],
                ], 'body' => ['data' => rtrim(strtr(base64_encode('<html><body>'.str_replace("\n", '<br>', htmlspecialchars($body)).'</body></html>'), '+/', '-_'), '=')],
            ]]);
        }

        return Http::response(['messages' => [['id' => $messageId]]]);
    });

    $this->actingAs($owner)->post("/integrations/{$account->id}/sync", ['full_rescan' => true, 'lookback_days' => 365])->assertRedirect();
    $match = ReconciliationMatch::query()->firstOrFail();
    expect($match->status->value)->toBe('needs_review');
    $this->actingAs($owner)->get('/reconciliation')->assertOk()->assertInertia(fn ($page) => $page
        ->where('matches.0.extraction_item.line_items.0.name', 'Game One'));
    $this->actingAs($owner)->post("/reconciliation/matches/{$match->id}/create-new")->assertRedirect();
    $this->actingAs($owner)->post("/integrations/{$account->id}/sync", ['full_rescan' => true, 'lookback_days' => 365])->assertRedirect();
    $messageId = 'steam-copy';
    $this->actingAs($owner)->post("/integrations/{$account->id}/sync", ['full_rescan' => true, 'lookback_days' => 365])->assertRedirect();

    expect(Transaction::query()->forOwner($owner)->count())->toBe(1)
        ->and(Transaction::query()->forOwner($owner)->firstOrFail()->amount)->toBe('61700.00')
        ->and(SyncCursor::query()->where('connected_account_id', $account->id)->where('cursor_key', 'email_sync')->value('cursor_value'))->toBe('{"after_timestamp":1800000000}');
    $this->actingAs($owner)->get('/transactions')->assertOk()->assertInertia(fn ($page) => $page
        ->where('transactions.0.line_items.0.amount', '25750.00')
        ->where('transactions.0.line_items.1.amount', '35950.00'));
    Http::assertSent(fn ($request) => str_contains((string) ($request['q'] ?? ''), 'after:'.now()->subDays(365)->timestamp));
});

it('continues a capped historical scan without changing the live cursor', function (): void {
    $owner = User::factory()->create();
    $account = ConnectedAccount::query()->create([
        'user_id' => $owner->id, 'provider' => 'gmail', 'display_name' => 'Test Gmail',
        'provider_account_id' => 'paged-test', 'status' => 'active',
        'access_token_encrypted' => EncryptedCredential::fromPlaintext('test-token')->ciphertext(),
        'token_expires_at' => now()->addHour(),
    ]);
    SyncCursor::query()->create(['connected_account_id' => $account->id, 'cursor_key' => 'email_sync', 'cursor_value' => '{"after_timestamp":1800000000}']);
    Http::fake(function ($request) {
        $page = (int) ($request['pageToken'] ?? 0);

        return Http::response($page < 10 ? ['nextPageToken' => (string) ($page + 1)] : []);
    });
    $this->actingAs($owner)->post("/integrations/{$account->id}/sync", ['full_rescan' => true, 'lookback_days' => 365])->assertRedirect();
    $saved = SyncCursor::query()->where('connected_account_id', $account->id)->where('cursor_key', 'email_backfill_365')->value('cursor_value');
    expect(json_decode($saved, true)['page_token'])->toBe('10');
    expect(SyncRun::query()->latest('id')->firstOrFail()->error_message)->toContain('masih ada halaman');
    $this->actingAs($owner)->post("/integrations/{$account->id}/sync", ['full_rescan' => true, 'lookback_days' => 365])->assertRedirect();
    expect(SyncCursor::query()->where('connected_account_id', $account->id)->where('cursor_key', 'email_backfill_365')->exists())->toBeFalse()
        ->and(SyncCursor::query()->where('connected_account_id', $account->id)->where('cursor_key', 'email_sync')->value('cursor_value'))->toBe('{"after_timestamp":1800000000}');
});

it('does not run overlapping email syncs for the same owner', function (): void {
    $owner = User::factory()->create();
    $account = ConnectedAccount::query()->create(['user_id' => $owner->id, 'provider' => 'gmail', 'display_name' => 'Test', 'status' => 'active']);
    $lock = Cache::lock('email-sync-owner-'.$owner->id, 60);
    expect($lock->get())->toBeTrue();
    $run = SyncRun::query()->create(['connected_account_id' => $account->id, 'status' => 'queued']);
    SyncConnectedAccountJob::dispatchSync($run->id, 365);
    expect($run->fresh()->error_code)->toBe('SYNC_BUSY');
    $lock->release();
});

it('does not fall back to a guessed transaction when the Steam total is inconsistent', function (): void {
    $owner = User::factory()->create();
    $account = ConnectedAccount::query()->create(['user_id' => $owner->id, 'provider' => 'gmail', 'display_name' => 'Test', 'status' => 'active']);
    $message = SourceMessage::query()->create([
        'connected_account_id' => $account->id, 'external_message_id' => 'bad-total',
        'sender' => 'Steam Support <noreply@steampowered.com>', 'subject' => 'Thank you for your Steam purchase!',
        'received_at' => now(), 'payload_hash' => str_repeat('a', 64), 'processing_status' => 'queued',
        'body_encrypted' => "Game One\nSubtotal (excl. VAT): Rp 23 198\nVAT at 11%: Rp 2 552\nTotal: Rp 25 750\nInvoice: 123456789012345\nDate issued: 7 Aug, 2026 @ 9:17pm WIB\nYour total for this transaction: Rp 26 000",
    ]);

    $result = app(AiExtractionPipelineService::class)->extractFromSourceMessage($owner, $message);
    expect($result->error_code)->toBe('STEAM_RECEIPT_UNPARSED')
        ->and($result->items)->toHaveCount(0)
        ->and(Transaction::query()->forOwner($owner)->count())->toBe(0);
});

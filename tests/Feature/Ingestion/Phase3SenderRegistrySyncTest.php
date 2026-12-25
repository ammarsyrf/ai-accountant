<?php

declare(strict_types=1);

use App\Domains\Ingestion\Connectors\GmailMessageFetcher;
use App\Domains\Ingestion\Models\SenderRegistry;
use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Models\User;
use App\Support\Security\EncryptedCredential;
use Database\Seeders\SenderRegistrySeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('Phase 3: SenderRegistrySeeder seeds active senders and GmailMessageFetcher uses registry + stores last_history_id', function (): void {
    $this->seed(SenderRegistrySeeder::class);
    $this->seed(SenderRegistrySeeder::class);

    expect(SenderRegistry::query()->count())->toBe(9)
        ->and(SenderRegistry::activeFromPatterns())->toContain('ocbc.id', 'gopay.co.id', 'gojek.com', 'bca.co.id', 'jago.com');

    SenderRegistry::query()->create([
        'slug' => 'inactive-bank',
        'name' => 'Inactive Bank',
        'kind' => 'bank',
        'from_patterns' => ['inactive.example.com'],
        'is_active' => false,
    ]);

    Http::fake([
        'https://gmail.googleapis.com/gmail/v1/users/me/messages?*' => Http::response([
            'messages' => [
                ['id' => 'gm-p3-1'],
            ],
        ], 200),
        'https://gmail.googleapis.com/gmail/v1/users/me/messages/gm-p3-1*' => Http::response([
            'id' => 'gm-p3-1',
            'historyId' => '987654',
            'internalDate' => (string) (1765000300 * 1000),
            'snippet' => 'Transaksi kartu kredit',
            'payload' => [
                'mimeType' => 'text/plain',
                'headers' => [
                    ['name' => 'From', 'value' => 'OCBC <noreply@ocbc.id>'],
                    ['name' => 'Subject', 'value' => 'Notifikasi Transaksi'],
                ],
                'body' => [
                    'data' => rtrim(strtr(base64_encode('Transaksi Rp 50.000'), '+/', '-_'), '='),
                ],
            ],
        ], 200),
    ]);

    $user = User::factory()->create();
    $account = ConnectedAccount::query()->create([
        'user_id' => $user->id,
        'provider' => IntegrationProvider::Gmail,
        'provider_account_id' => 'gmail-p3',
        'display_name' => 'Owner',
        'email_address' => 'owner@example.com',
        'access_token_encrypted' => EncryptedCredential::fromPlaintext('access-p3')->ciphertext(),
        'status' => ConnectionStatus::Active,
    ]);

    $batch = app(GmailMessageFetcher::class)->fetchMessages($account, 'access-p3', null, 10);

    expect($batch->messages)->toHaveCount(1)
        ->and($account->fresh()->last_history_id)->toBe('987654')
        ->and($account->fresh()->initial_sync_at)->not->toBeNull();

    Http::assertSent(function ($request): bool {
        if (! str_contains($request->url(), 'users/me/messages?')) {
            return false;
        }
        $q = (string) ($request->data()['q'] ?? '');

        return str_contains($q, 'from:ocbc.id')
            && str_contains($q, 'from:gojek.com')
            && str_contains($q, 'newer_than:90d')
            && ! str_contains($q, 'inactive.example.com');
    });
});

test('Phase 3: email sync command is scheduled every minute with overlap protection', function (): void {
    $events = app(Schedule::class)->events();
    $syncEvent = collect($events)->first(fn ($event): bool => str_contains((string) $event->command, 'accountant:sync-emails'));

    expect($syncEvent)->not->toBeNull()
        ->and($syncEvent->expression)->toBe('* * * * *')
        ->and($syncEvent->withoutOverlapping)->toBeTrue()
        ->and($syncEvent->expiresAt)->toBe(2);
});

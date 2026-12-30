<?php

declare(strict_types=1);

use App\Domains\Ingestion\Connectors\GmailMessageFetcher;
use App\Domains\Integrations\Exceptions\IntegrationException;
use App\Domains\Integrations\Models\ConnectedAccount;
use Illuminate\Support\Facades\Http;

it('skips 404 deleted messages, retries transient 429 responses, and fails fast on 401', function (): void {
    Http::fake([
        'https://gmail.googleapis.com/gmail/v1/users/me/messages?*' => Http::response([
            'messages' => [
                ['id' => 'gone-404'],
                ['id' => 'retry-429'],
            ],
        ], 200),
        'https://gmail.googleapis.com/gmail/v1/users/me/messages/gone-404*' => Http::response(['error' => ['code' => 404]], 404),
        'https://gmail.googleapis.com/gmail/v1/users/me/messages/retry-429*' => Http::sequence()
            ->push(['error' => ['code' => 429]], 429)
            ->push([
                'id' => 'retry-429',
                'internalDate' => (string) (now()->timestamp * 1000),
                'payload' => [
                    'headers' => [
                        ['name' => 'From', 'value' => 'BCA <bca@bca.co.id>'],
                        ['name' => 'Subject', 'value' => 'Transaksi Berhasil'],
                    ],
                    'body' => ['data' => rtrim(strtr(base64_encode('Rp 25.000'), '+/', '-_'), '=')],
                ],
            ], 200),
    ]);

    $account = new ConnectedAccount;
    $batch = (new GmailMessageFetcher)->fetchMessages($account, 'tok', null, 10);

    expect($batch->messages)->toHaveCount(1)
        ->and($batch->messages[0]->externalMessageId)->toBe('retry-429');
});

it('fails fast on 401 responses with HTTP status included', function (): void {
    Http::fake([
        'https://gmail.googleapis.com/gmail/v1/users/me/messages?*' => Http::response([
            'messages' => [['id' => 'unauth-401']],
        ], 200),
        'https://gmail.googleapis.com/gmail/v1/users/me/messages/unauth-401*' => Http::response(['error' => ['code' => 401]], 401),
    ]);

    $account = new ConnectedAccount;

    expect(fn () => (new GmailMessageFetcher)->fetchMessages($account, 'tok', null, 10))
        ->toThrow(IntegrationException::class, 'HTTP 401');
});

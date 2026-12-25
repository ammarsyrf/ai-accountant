<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

it('registers Gmail Pub/Sub watch immediately when a new user signs in via Google', function (): void {
    Config::set('services.gmail.client_id', 'test-client-id');
    Config::set('services.gmail.client_secret', 'test-client-secret');
    Config::set('services.gmail.pubsub_topic', 'projects/test-proj/topics/gmail-push');

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'ya29.test-access-token',
            'refresh_token' => '1//test-refresh-token',
            'expires_in' => 3600,
            'scope' => 'openid email profile https://www.googleapis.com/auth/gmail.readonly',
        ], 200),
        'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
            'sub' => 'google-sub-123',
            'email' => 'newuser@example.com',
            'name' => 'New User',
        ], 200),
        'https://gmail.googleapis.com/gmail/v1/users/me/watch' => Http::response([
            'historyId' => '12345',
            'expiration' => '1799999999000',
        ], 200),
    ]);

    $this->withSession([
        'google_auth_oauth' => [
            'state' => 'valid-state-token',
            'code_verifier' => 'valid-code-verifier',
        ],
    ])->get('/auth/google/callback?state=valid-state-token&code=auth-code-123')
        ->assertRedirect(route('foundation.status'));

    expect(User::query()->where('email', 'newuser@example.com')->exists())->toBeTrue();

    Http::assertSent(fn ($request): bool => $request->url() === 'https://gmail.googleapis.com/gmail/v1/users/me/watch'
        && $request['topicName'] === 'projects/test-proj/topics/gmail-push'
        && $request['labelIds'] === ['INBOX']);
});

it('does not block login when Gmail Pub/Sub watch registration fails', function (): void {
    Config::set('services.gmail.client_id', 'test-client-id');
    Config::set('services.gmail.client_secret', 'test-client-secret');
    Config::set('services.gmail.pubsub_topic', 'projects/test-proj/topics/gmail-push');

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'ya29.test-access-token',
            'refresh_token' => '1//test-refresh-token',
            'expires_in' => 3600,
            'scope' => 'openid email profile https://www.googleapis.com/auth/gmail.readonly',
        ], 200),
        'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
            'sub' => 'google-sub-456',
            'email' => 'watchfail@example.com',
            'name' => 'Watch Fail User',
        ], 200),
        'https://gmail.googleapis.com/gmail/v1/users/me/watch' => Http::response(['error' => 'unavailable'], 503),
    ]);

    $this->withSession([
        'google_auth_oauth' => [
            'state' => 'valid-state-token-2',
            'code_verifier' => 'valid-code-verifier-2',
        ],
    ])->get('/auth/google/callback?state=valid-state-token-2&code=auth-code-456')
        ->assertRedirect(route('foundation.status'));

    expect(User::query()->where('email', 'watchfail@example.com')->exists())->toBeTrue();
});

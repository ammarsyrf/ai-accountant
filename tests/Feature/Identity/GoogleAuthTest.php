<?php

declare(strict_types=1);

use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('reports Google sign-in availability and rejects incomplete configuration', function (): void {
    config()->set('services.gmail.client_id', 'google-client-id');
    config()->set('services.gmail.client_secret', '');

    $this->get('/login')->assertInertia(fn ($page) => $page
        ->component('Auth/Login')
        ->where('googleAuthAvailable', false)
        ->where('googleRedirectUri', route('auth.google.callback')));

    $this->get('/auth/google')->assertRedirect(route('login'))->assertSessionHasErrors('email');

    config()->set('services.gmail.client_secret', 'google-client-secret');
    $this->get('/login')->assertInertia(fn ($page) => $page->where('googleAuthAvailable', true));
});

it('redirects to Google OAuth account chooser and signs in + connects Gmail for matching user', function (): void {
    config()->set('services.gmail.client_id', 'google-client-id');
    config()->set('services.gmail.client_secret', 'google-client-secret');
    config()->set('services.gmail.redirect', 'http://localhost:8000/api/v1/integrations/oauth/gmail/callback');

    $user = User::factory()->create([
        'email' => 'owner@gmail.com',
    ]);

    $redirectResponse = $this->get('/auth/google');
    $redirectResponse->assertRedirect();

    $location = (string) $redirectResponse->headers->get('Location');
    expect($location)
        ->toContain('accounts.google.com/o/oauth2/v2/auth')
        ->toContain('select_account')
        ->not->toContain('gmail.readonly');

    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    expect($query['redirect_uri'])->toBe(route('auth.google.callback'))
        ->and($query['scope'])->toBe('openid email profile');

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'ya29.mock-token',
            'refresh_token' => '1//mock-refresh',
            'expires_in' => 3600,
            'scope' => 'openid email profile https://www.googleapis.com/auth/gmail.readonly',
        ], 200),
        'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
            'sub' => 'google-sub-123',
            'name' => 'Owner Gmail',
            'email' => 'owner@gmail.com',
        ], 200),
    ]);

    $callbackResponse = $this->get('/auth/google/callback?state='.$query['state'].'&code=auth-code-123');

    $callbackResponse->assertRedirect(route('foundation.status'));
    $this->assertAuthenticatedAs($user);

    expect(ConnectedAccount::query()
        ->where('user_id', $user->id)
        ->where('provider', IntegrationProvider::Gmail)
        ->where('email_address', 'owner@gmail.com')
        ->exists())->toBeTrue();
});

it('auto-registers and signs in a new Google user even when other accounts already exist', function (): void {
    config()->set('services.gmail.client_id', 'google-client-id');
    config()->set('services.gmail.client_secret', 'google-client-secret');
    config()->set('services.gmail.redirect', 'http://localhost:8000/api/v1/integrations/oauth/gmail/callback');
    config()->set('accountant.allow_registration', false);

    User::factory()->create(['email' => 'existing@ai-accountant.local']);

    $redirectResponse = $this->get('/auth/google');
    parse_str((string) parse_url((string) $redirectResponse->headers->get('Location'), PHP_URL_QUERY), $query);

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'ya29.new-user-token',
            'refresh_token' => '1//new-user-refresh',
            'expires_in' => 3600,
            'scope' => 'openid email profile https://www.googleapis.com/auth/gmail.readonly',
        ], 200),
        'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
            'sub' => 'google-sub-new-999',
            'name' => 'New Google User',
            'email' => 'newuser@gmail.com',
        ], 200),
    ]);

    $callbackResponse = $this->get('/auth/google/callback?state='.$query['state'].'&code=new-user-code');

    $callbackResponse->assertRedirect(route('foundation.status'));

    $createdUser = User::query()->where('email', 'newuser@gmail.com')->first();
    expect($createdUser)->not->toBeNull();
    $this->assertAuthenticatedAs($createdUser);

    expect(ConnectedAccount::query()
        ->where('user_id', $createdUser->id)
        ->where('provider', IntegrationProvider::Gmail)
        ->where('email_address', 'newuser@gmail.com')
        ->exists())->toBeTrue();
});

it('signs in with minimal identity scopes without creating a Gmail connected account', function (): void {
    config()->set('services.gmail.client_id', 'google-client-id');
    config()->set('services.gmail.client_secret', 'google-client-secret');
    config()->set('services.gmail.redirect', 'http://localhost:8000/api/v1/integrations/oauth/gmail/callback');

    $redirectResponse = $this->get('/auth/google');
    parse_str((string) parse_url((string) $redirectResponse->headers->get('Location'), PHP_URL_QUERY), $query);

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'ya29.login-only',
            'expires_in' => 3600,
            'scope' => 'openid email profile',
        ], 200),
        'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
            'sub' => 'google-sub-min-1',
            'name' => 'Minimal Scope User',
            'email' => 'minimal@gmail.com',
        ], 200),
    ]);

    $this->get('/auth/google/callback?state='.$query['state'].'&code=login-only-code')
        ->assertRedirect(route('foundation.status'));

    $user = User::query()->where('email', 'minimal@gmail.com')->firstOrFail();
    $this->assertAuthenticatedAs($user);
    expect(ConnectedAccount::query()->where('user_id', $user->id)->exists())->toBeFalse();
});

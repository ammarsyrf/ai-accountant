<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Connectors;

use App\Domains\Integrations\Contracts\OAuthConnectorContract;
use App\Domains\Integrations\DTOs\OAuthTokenPayload;
use App\Domains\Integrations\Exceptions\IntegrationException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

final class GmailOAuthConnector implements OAuthConnectorContract
{
    public function provider(): string
    {
        return 'gmail';
    }

    public function defaultScopes(): array
    {
        return [
            'openid',
            'email',
            'profile',
            'https://www.googleapis.com/auth/gmail.readonly',
        ];
    }

    /**
     * Minimal identity scopes for sign-in (incremental authorization).
     *
     * @return list<string>
     */
    public function loginScopes(): array
    {
        return ['openid', 'email', 'profile'];
    }

    /**
     * @param  list<string>|null  $scopes
     */
    public function authorizationUrl(string $state, string $codeChallenge, ?string $redirectUri = null, ?array $scopes = null): string
    {
        $clientId = (string) config('services.gmail.client_id');
        $redirect = $redirectUri ?? (string) config('services.gmail.redirect');

        if ($clientId === '' || $redirect === '') {
            throw new IntegrationException('Gmail OAuth client configuration is missing.');
        }

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirect,
            'response_type' => 'code',
            'scope' => implode(' ', $scopes ?? $this->defaultScopes()),
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'access_type' => 'offline',
            'prompt' => 'select_account consent',
        ]);

        return "https://accounts.google.com/o/oauth2/v2/auth?{$query}";
    }

    public function exchangeCode(string $code, string $codeVerifier, ?string $redirectUri = null): OAuthTokenPayload
    {
        $response = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
            'client_id' => (string) config('services.gmail.client_id'),
            'client_secret' => (string) config('services.gmail.client_secret'),
            'redirect_uri' => $redirectUri ?? (string) config('services.gmail.redirect'),
            'grant_type' => 'authorization_code',
            'code' => $code,
            'code_verifier' => $codeVerifier,
        ]);

        if (! $response->successful()) {
            throw new IntegrationException('Failed to exchange Gmail authorization code.');
        }

        $tokenData = $response->json();
        $accessToken = (string) ($tokenData['access_token'] ?? '');
        if ($accessToken === '') {
            throw new IntegrationException('Gmail token response missing access_token.');
        }

        $profile = Http::withToken($accessToken)
            ->timeout(15)
            ->get('https://www.googleapis.com/oauth2/v3/userinfo');

        if (! $profile->successful()) {
            throw new IntegrationException('Failed to fetch Gmail account profile.');
        }

        $user = $profile->json();
        $providerId = (string) ($user['sub'] ?? '');
        if ($providerId === '') {
            throw new IntegrationException('Gmail profile missing subject identifier.');
        }

        $expiresIn = isset($tokenData['expires_in']) ? (int) $tokenData['expires_in'] : 3600;
        $scopes = isset($tokenData['scope']) && is_string($tokenData['scope'])
            ? array_values(array_filter(explode(' ', $tokenData['scope'])))
            : $this->defaultScopes();

        return new OAuthTokenPayload(
            providerAccountId: $providerId,
            displayName: (string) ($user['name'] ?? $user['email'] ?? 'Gmail Account'),
            emailAddress: isset($user['email']) ? (string) $user['email'] : null,
            accessToken: $accessToken,
            refreshToken: isset($tokenData['refresh_token']) ? (string) $tokenData['refresh_token'] : null,
            expiresAt: CarbonImmutable::now('UTC')->addSeconds(max(60, $expiresIn)),
            scopes: $scopes,
        );
    }

    public function refreshToken(string $refreshToken): OAuthTokenPayload
    {
        $response = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
            'client_id' => (string) config('services.gmail.client_id'),
            'client_secret' => (string) config('services.gmail.client_secret'),
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]);

        if (! $response->successful()) {
            throw new IntegrationException('Failed to refresh Gmail access token.');
        }

        $tokenData = $response->json();
        $accessToken = (string) ($tokenData['access_token'] ?? '');
        if ($accessToken === '') {
            throw new IntegrationException('Gmail refresh response missing access_token.');
        }

        $expiresIn = isset($tokenData['expires_in']) ? (int) $tokenData['expires_in'] : 3600;

        return new OAuthTokenPayload(
            providerAccountId: '',
            displayName: '',
            emailAddress: null,
            accessToken: $accessToken,
            refreshToken: isset($tokenData['refresh_token']) ? (string) $tokenData['refresh_token'] : null,
            expiresAt: CarbonImmutable::now('UTC')->addSeconds(max(60, $expiresIn)),
            scopes: $this->defaultScopes(),
        );
    }

    public function revokeToken(string $token): void
    {
        Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/revoke', [
            'token' => $token,
        ]);
    }
}

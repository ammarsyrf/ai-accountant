<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Connectors;

use App\Domains\Integrations\Contracts\OAuthConnectorContract;
use App\Domains\Integrations\DTOs\OAuthTokenPayload;
use App\Domains\Integrations\Exceptions\IntegrationException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

final class OutlookOAuthConnector implements OAuthConnectorContract
{
    public function provider(): string
    {
        return 'outlook';
    }

    public function defaultScopes(): array
    {
        return [
            'offline_access',
            'User.Read',
            'Mail.Read',
        ];
    }

    public function authorizationUrl(string $state, string $codeChallenge): string
    {
        $clientId = (string) config('services.outlook.client_id');
        $redirect = (string) config('services.outlook.redirect');
        $tenant = (string) config('services.outlook.tenant', 'common');

        if ($clientId === '' || $redirect === '') {
            throw new IntegrationException('Outlook OAuth client configuration is missing.');
        }

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirect,
            'response_type' => 'code',
            'scope' => implode(' ', $this->defaultScopes()),
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'response_mode' => 'query',
        ]);

        return "https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/authorize?{$query}";
    }

    public function exchangeCode(string $code, string $codeVerifier): OAuthTokenPayload
    {
        $tenant = (string) config('services.outlook.tenant', 'common');

        $response = Http::asForm()->timeout(15)->post("https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/token", [
            'client_id' => (string) config('services.outlook.client_id'),
            'client_secret' => (string) config('services.outlook.client_secret'),
            'redirect_uri' => (string) config('services.outlook.redirect'),
            'grant_type' => 'authorization_code',
            'code' => $code,
            'code_verifier' => $codeVerifier,
        ]);

        if (! $response->successful()) {
            throw new IntegrationException('Failed to exchange Outlook authorization code.');
        }

        $tokenData = $response->json();
        $accessToken = (string) ($tokenData['access_token'] ?? '');
        if ($accessToken === '') {
            throw new IntegrationException('Outlook token response missing access_token.');
        }

        $profile = Http::withToken($accessToken)
            ->timeout(15)
            ->get('https://graph.microsoft.com/v1.0/me');

        if (! $profile->successful()) {
            throw new IntegrationException('Failed to fetch Microsoft Graph profile.');
        }

        $user = $profile->json();
        $providerId = (string) ($user['id'] ?? '');
        if ($providerId === '') {
            throw new IntegrationException('Microsoft Graph profile missing id.');
        }

        $email = $user['mail'] ?? $user['userPrincipalName'] ?? null;
        $expiresIn = isset($tokenData['expires_in']) ? (int) $tokenData['expires_in'] : 3600;
        $scopes = isset($tokenData['scope']) && is_string($tokenData['scope'])
            ? array_values(array_filter(explode(' ', $tokenData['scope'])))
            : $this->defaultScopes();

        return new OAuthTokenPayload(
            providerAccountId: $providerId,
            displayName: (string) ($user['displayName'] ?? $email ?? 'Outlook Account'),
            emailAddress: is_string($email) ? $email : null,
            accessToken: $accessToken,
            refreshToken: isset($tokenData['refresh_token']) ? (string) $tokenData['refresh_token'] : null,
            expiresAt: CarbonImmutable::now('UTC')->addSeconds(max(60, $expiresIn)),
            scopes: $scopes,
        );
    }

    public function refreshToken(string $refreshToken): OAuthTokenPayload
    {
        $tenant = (string) config('services.outlook.tenant', 'common');

        $response = Http::asForm()->timeout(15)->post("https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/token", [
            'client_id' => (string) config('services.outlook.client_id'),
            'client_secret' => (string) config('services.outlook.client_secret'),
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'scope' => implode(' ', $this->defaultScopes()),
        ]);

        if (! $response->successful()) {
            throw new IntegrationException('Failed to refresh Outlook access token.');
        }

        $tokenData = $response->json();
        $accessToken = (string) ($tokenData['access_token'] ?? '');
        if ($accessToken === '') {
            throw new IntegrationException('Outlook refresh response missing access_token.');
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
        // Microsoft v2.0 OAuth does not support per-token revocation via public HTTP endpoint.
    }
}

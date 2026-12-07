<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Services;

use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Exceptions\IntegrationException;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Support\Security\EncryptedCredential;
use Throwable;

final class OAuthTokenManager
{
    public function __construct(
        private readonly ConnectorRegistry $registry,
    ) {}

    public function ensureValidAccessToken(ConnectedAccount $account): string
    {
        if ($account->status === ConnectionStatus::Disconnected) {
            throw new IntegrationException('Connected account is disconnected.');
        }

        if ($account->access_token_encrypted === null) {
            throw new IntegrationException('Connected account has no stored access token.');
        }

        $expiresAt = $account->token_expires_at;
        if ($expiresAt === null || $expiresAt->isFuture() && $expiresAt->gt(now()->utc()->addSeconds(60))) {
            return EncryptedCredential::fromCiphertext($account->access_token_encrypted)->reveal();
        }

        if ($account->refresh_token_encrypted === null) {
            $account->forceFill(['status' => ConnectionStatus::ReauthRequired])->save();

            throw new IntegrationException('Access token expired and no refresh token is available.');
        }

        try {
            $connector = $this->registry->forProvider($account->provider->value);
            $plainRefresh = EncryptedCredential::fromCiphertext($account->refresh_token_encrypted)->reveal();
            $refreshed = $connector->refreshToken($plainRefresh);

            $account->forceFill([
                'access_token_encrypted' => EncryptedCredential::fromPlaintext($refreshed->accessToken)->ciphertext(),
                'refresh_token_encrypted' => $refreshed->refreshToken !== null
                    ? EncryptedCredential::fromPlaintext($refreshed->refreshToken)->ciphertext()
                    : $account->refresh_token_encrypted,
                'token_expires_at' => $refreshed->expiresAt,
                'status' => ConnectionStatus::Active,
            ])->save();

            return $refreshed->accessToken;
        } catch (Throwable $e) {
            $account->forceFill(['status' => ConnectionStatus::ReauthRequired])->save();

            throw new IntegrationException('OAuth token refresh failed; re-authentication required.', 0, $e);
        }
    }
}

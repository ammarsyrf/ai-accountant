<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Services;

use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Integrations\DTOs\OAuthTokenPayload;
use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Enums\SyncRunStatus;
use App\Domains\Integrations\Exceptions\IntegrationException;
use App\Domains\Integrations\Jobs\SyncConnectedAccountJob;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Models\SyncRun;
use App\Models\User;
use App\Support\Security\EncryptedCredential;
use Illuminate\Http\Request;
use Throwable;

final class IntegrationService
{
    public function __construct(
        private readonly ConnectorRegistry $registry,
        private readonly AuditLogger $audit,
    ) {}

    public function connectFromOAuth(
        User $owner,
        IntegrationProvider $provider,
        OAuthTokenPayload $payload,
        ?Request $request = null,
    ): ConnectedAccount {
        $existing = ConnectedAccount::query()
            ->where('user_id', $owner->id)
            ->where('provider', $provider->value)
            ->where('provider_account_id', $payload->providerAccountId)
            ->first();

        $refreshTokenEncrypted = $payload->refreshToken !== null
            ? EncryptedCredential::fromPlaintext($payload->refreshToken)->ciphertext()
            : $existing?->refresh_token_encrypted;

        $account = ConnectedAccount::query()->updateOrCreate(
            [
                'user_id' => $owner->id,
                'provider' => $provider->value,
                'provider_account_id' => $payload->providerAccountId,
            ],
            [
                'display_name' => $payload->displayName,
                'email_address' => $payload->emailAddress,
                'access_token_encrypted' => EncryptedCredential::fromPlaintext($payload->accessToken)->ciphertext(),
                'refresh_token_encrypted' => $refreshTokenEncrypted,
                'token_expires_at' => $payload->expiresAt,
                'scopes' => $payload->scopes,
                'status' => ConnectionStatus::Active,
            ],
        );

        $this->audit->record(
            action: 'integration.connected',
            actor: $owner,
            auditable: $account,
            newValues: [
                'provider' => $provider->value,
                'email_address' => $account->email_address,
                'scopes' => $account->scopes,
            ],
            request: $request,
        );

        return $account;
    }

    public function disconnect(User $owner, ConnectedAccount $account, ?Request $request = null): ConnectedAccount
    {
        if (! $account->isOwnedBy($owner)) {
            throw new IntegrationException('You do not own this connected account.');
        }

        $tokenToRevoke = $account->refresh_token_encrypted ?? $account->access_token_encrypted;
        if ($tokenToRevoke !== null) {
            try {
                $token = EncryptedCredential::fromCiphertext($tokenToRevoke)->reveal();
                $this->registry->forProvider($account->provider->value)->revokeToken($token);
            } catch (Throwable) {
                // Best-effort remote revoke; local token wipe must always succeed.
            }
        }

        $account->forceFill([
            'access_token_encrypted' => null,
            'refresh_token_encrypted' => null,
            'token_expires_at' => null,
            'status' => ConnectionStatus::Disconnected,
        ])->save();

        $this->audit->record(
            action: 'integration.disconnected',
            actor: $owner,
            auditable: $account,
            newValues: [
                'provider' => $account->provider->value,
                'status' => ConnectionStatus::Disconnected->value,
            ],
            request: $request,
        );

        return $account->fresh() ?? $account;
    }

    public function queueSync(User $owner, ConnectedAccount $account, ?Request $request = null): SyncRun
    {
        if (! $account->isOwnedBy($owner)) {
            throw new IntegrationException('You do not own this connected account.');
        }

        if ($account->status !== ConnectionStatus::Active) {
            throw new IntegrationException('Only active connected accounts can be synced.');
        }

        $correlationId = $request?->attributes->get('correlation_id');

        $syncRun = SyncRun::query()->create([
            'connected_account_id' => $account->id,
            'status' => SyncRunStatus::Queued,
            'correlation_id' => is_string($correlationId) ? $correlationId : null,
        ]);

        SyncConnectedAccountJob::dispatch($syncRun->id)->afterCommit();

        return $syncRun;
    }
}

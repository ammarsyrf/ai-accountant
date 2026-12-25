<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Services;

use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Models\ConnectedAccount;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class GmailWatchService
{
    public function __construct(
        private readonly OAuthTokenManager $tokenManager,
    ) {}

    /**
     * Register or renew Gmail Pub/Sub push watch for one active Gmail account.
     * Returns the Google expiration timestamp on success, or null when skipped/failed.
     */
    public function register(ConnectedAccount $account): ?string
    {
        if ($account->provider !== IntegrationProvider::Gmail || $account->status !== ConnectionStatus::Active) {
            return null;
        }

        $topic = config('services.gmail.pubsub_topic');
        if (! is_string($topic) || trim($topic) === '') {
            return null;
        }

        try {
            $token = $this->tokenManager->ensureValidAccessToken($account);
            $response = Http::withToken($token)
                ->timeout(15)
                ->post('https://gmail.googleapis.com/gmail/v1/users/me/watch', [
                    'topicName' => trim($topic),
                    'labelIds' => ['INBOX'],
                ]);

            if ($response->successful()) {
                return (string) ($response->json('expiration') ?? '');
            }

            Log::warning('Gmail watch registration failed.', [
                'connected_account_id' => $account->id,
                'email_address' => $account->email_address,
                'status' => $response->status(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Gmail watch registration error.', [
                'connected_account_id' => $account->id,
                'email_address' => $account->email_address,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }
}

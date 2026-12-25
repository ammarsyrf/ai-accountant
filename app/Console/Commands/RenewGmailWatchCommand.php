<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Services\OAuthTokenManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

final class RenewGmailWatchCommand extends Command
{
    protected $signature = 'accountant:gmail-watch-renew';

    protected $description = 'Register or renew Gmail Pub/Sub push watch for active Gmail accounts';

    public function handle(OAuthTokenManager $tokenManager): int
    {
        $topic = config('services.gmail.pubsub_topic');
        if (! is_string($topic) || trim($topic) === '') {
            $this->warn('GMAIL_PUBSUB_TOPIC is not configured; skipping Gmail watch renewal.');

            return self::SUCCESS;
        }

        $accounts = ConnectedAccount::query()
            ->where('provider', IntegrationProvider::Gmail)
            ->where('status', ConnectionStatus::Active)
            ->get();

        foreach ($accounts as $account) {
            try {
                $token = $tokenManager->ensureValidAccessToken($account);
                $response = Http::withToken($token)
                    ->timeout(15)
                    ->post('https://gmail.googleapis.com/gmail/v1/users/me/watch', [
                        'topicName' => trim($topic),
                        'labelIds' => ['INBOX'],
                    ]);

                if ($response->successful()) {
                    $this->info("Watch renewed for {$account->email_address} (expiration: {$response->json('expiration')}).");
                } else {
                    $this->error("Watch failed for {$account->email_address}: HTTP {$response->status()}");
                }
            } catch (Throwable $e) {
                $this->error("Watch error for {$account->email_address}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}

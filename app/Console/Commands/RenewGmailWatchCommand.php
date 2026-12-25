<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Services\GmailWatchService;
use Illuminate\Console\Command;

final class RenewGmailWatchCommand extends Command
{
    protected $signature = 'accountant:gmail-watch-renew';

    protected $description = 'Register or renew Gmail Pub/Sub push watch for active Gmail accounts';

    public function handle(GmailWatchService $watchService): int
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
            $expiration = $watchService->register($account);
            if ($expiration !== null) {
                $this->info("Watch renewed for {$account->email_address} (expiration: {$expiration}).");
            } else {
                $this->error("Watch failed for {$account->email_address}. Check logs for details.");
            }
        }

        return self::SUCCESS;
    }
}

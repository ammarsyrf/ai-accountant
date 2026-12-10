<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Services\IntegrationService;
use App\Models\User;
use Illuminate\Console\Command;

final class SyncFinancialEmailsCommand extends Command
{
    protected $signature = 'accountant:sync-emails
        {--user= : Only sync this user id}
        {--account= : Only sync this connected account id}';

    protected $description = 'Queue a Gmail/Outlook sync for every active connected account so new financial emails become transactions automatically.';

    public function handle(IntegrationService $integrations): int
    {
        $accounts = ConnectedAccount::query()
            ->where('status', ConnectionStatus::Active->value)
            ->when($this->option('user') !== null, fn ($q) => $q->where('user_id', (int) $this->option('user')))
            ->when($this->option('account') !== null, fn ($q) => $q->whereKey((int) $this->option('account')))
            ->get();

        if ($accounts->isEmpty()) {
            $this->info('No active connected accounts to sync.');

            return self::SUCCESS;
        }

        $queued = 0;
        foreach ($accounts as $account) {
            $owner = User::query()->find($account->user_id);
            if (! $owner instanceof User) {
                continue;
            }

            try {
                $integrations->queueSync($owner, $account);
                $queued++;
            } catch (\Throwable $e) {
                $this->warn("Skipped account {$account->id}: {$e->getMessage()}");
            }
        }

        $this->info("Queued {$queued} email sync run(s).");

        return self::SUCCESS;
    }
}

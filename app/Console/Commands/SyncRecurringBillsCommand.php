<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Planning\Services\RecurringBillService;
use App\Models\User;
use Illuminate\Console\Command;

final class SyncRecurringBillsCommand extends Command
{
    protected $signature = 'accountant:sync-recurring-bills';

    protected $description = 'Detect and refresh recurring bill estimates for owners with in-app reminders enabled.';

    public function handle(RecurringBillService $bills): int
    {
        $usersProcessed = 0;
        $billsSynced = 0;

        User::query()
            ->select(['id', 'preferences'])
            ->chunkById(100, static function ($users) use ($bills, &$usersProcessed, &$billsSynced): void {
                foreach ($users as $user) {
                    if (! $bills->reminderPreferences($user)['enabled']) {
                        continue;
                    }

                    $billsSynced += $bills->detectAndSync($user);
                    $usersProcessed++;
                }
            });

        $this->info("Synced {$billsSynced} recurring bill estimate(s) across {$usersProcessed} user(s).");

        return self::SUCCESS;
    }
}

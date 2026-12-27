<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Planning\Services\RecurringBillService;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

final class SyncRecurringBillsCommand extends Command
{
    public const LAST_RUN_CACHE_KEY = 'scheduler:sync_recurring_bills:last_run';

    public const LAST_DATE_CACHE_KEY = 'scheduler:sync_recurring_bills:last_date';

    protected $signature = 'accountant:sync-recurring-bills {--force : Run even if already completed today in Asia/Jakarta}';

    protected $description = 'Detect and refresh recurring bill estimates for owners with in-app reminders enabled.';

    public function handle(RecurringBillService $bills): int
    {
        $todayJakarta = now('Asia/Jakarta')->toDateString();

        if (! $this->option('force') && Cache::get(self::LAST_DATE_CACHE_KEY) === $todayJakarta) {
            Log::info('recurring_bills.sync.skipped_already_ran', [
                'date_jakarta' => $todayJakarta,
            ]);
            $this->info("Already synced recurring bill estimates for {$todayJakarta}. Use --force to re-run.");

            return self::SUCCESS;
        }

        $startedAt = microtime(true);
        $usersProcessed = 0;
        $billsSynced = 0;
        $skippedLocked = 0;

        User::query()
            ->select(['id', 'preferences'])
            ->chunkById(100, static function ($users) use ($bills, &$usersProcessed, &$billsSynced, &$skippedLocked): void {
                foreach ($users as $user) {
                    if (! $bills->reminderPreferences($user)['enabled']) {
                        continue;
                    }

                    try {
                        $billsSynced += $bills->detectAndSync($user);
                        $usersProcessed++;
                    } catch (LockTimeoutException) {
                        $skippedLocked++;
                        Log::warning('recurring_bills.sync.owner_locked', [
                            'user_id' => $user->id,
                        ]);
                    }
                }
            });

        $summary = [
            'status' => 'completed',
            'date_jakarta' => $todayJakarta,
            'ran_at' => now('Asia/Jakarta')->toIso8601String(),
            'users_processed' => $usersProcessed,
            'bills_synced' => $billsSynced,
            'skipped_locked' => $skippedLocked,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'forced' => (bool) $this->option('force'),
        ];

        Cache::forever(self::LAST_RUN_CACHE_KEY, $summary);
        Cache::forever(self::LAST_DATE_CACHE_KEY, $todayJakarta);
        Log::info('recurring_bills.sync.completed', $summary);

        $this->info("Synced {$billsSynced} recurring bill estimate(s) across {$usersProcessed} user(s) (skipped locked: {$skippedLocked}).");

        return self::SUCCESS;
    }
}

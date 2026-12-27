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
    public const RUNNING_LOCK_KEY = 'scheduler:sync_recurring_bills:running';

    public const LAST_RUN_CACHE_KEY = 'scheduler:sync_recurring_bills:last_run';

    public const LAST_DATE_CACHE_KEY = 'scheduler:sync_recurring_bills:last_date';

    protected $signature = 'accountant:sync-recurring-bills {--force : Run even if already completed today in Asia/Jakarta}';

    protected $description = 'Detect and refresh recurring bill estimates for owners with in-app reminders enabled.';

    public function handle(RecurringBillService $bills): int
    {
        $lock = Cache::lock(self::RUNNING_LOCK_KEY, 300);

        if (! $lock->get()) {
            Log::info('recurring_bills.sync.skipped_concurrent', [
                'date_jakarta' => now('Asia/Jakarta')->toDateString(),
            ]);
            $this->info('Recurring bill sync is already running.');

            return self::SUCCESS;
        }

        try {
            $todayJakarta = now('Asia/Jakarta')->toDateString();
            $forced = (bool) $this->option('force');

            if (! $forced && Cache::get(self::LAST_DATE_CACHE_KEY) === $todayJakarta) {
                Log::info('recurring_bills.sync.skipped_already_ran', [
                    'date_jakarta' => $todayJakarta,
                ]);
                $this->info("Already synced recurring bill estimates for {$todayJakarta}. Use --force to re-run.");

                return self::SUCCESS;
            }

            Log::info('recurring_bills.sync.started', [
                'date_jakarta' => $todayJakarta,
                'forced' => $forced,
            ]);

            $startedAt = microtime(true);
            $usersProcessed = 0;
            $billsSynced = 0;
            $skippedLocked = 0;
            $failedUsers = 0;

            User::query()
                ->select(['id', 'preferences'])
                ->chunkById(100, static function ($users) use ($bills, &$usersProcessed, &$billsSynced, &$skippedLocked, &$failedUsers): void {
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
                        } catch (\Throwable $e) {
                            $failedUsers++;
                            Log::error('recurring_bills.sync.owner_failed', [
                                'user_id' => $user->id,
                                'error' => class_basename($e),
                            ]);
                        }
                    }
                });

            $hasIssues = $skippedLocked > 0 || $failedUsers > 0;
            $status = match (true) {
                ! $hasIssues => 'completed',
                $usersProcessed > 0 => 'partial',
                default => 'failed',
            };

            $summary = [
                'status' => $status,
                'date_jakarta' => $todayJakarta,
                'ran_at' => now('Asia/Jakarta')->toIso8601String(),
                'users_processed' => $usersProcessed,
                'bills_synced' => $billsSynced,
                'skipped_locked' => $skippedLocked,
                'failed_users' => $failedUsers,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'forced' => $forced,
            ];

            Cache::forever(self::LAST_RUN_CACHE_KEY, $summary);

            if ($status === 'completed') {
                Cache::forever(self::LAST_DATE_CACHE_KEY, $todayJakarta);
                Log::info('recurring_bills.sync.completed', $summary);
            } else {
                Log::warning('recurring_bills.sync.incomplete', $summary);
            }

            $this->info("Recurring bill sync {$status}: {$billsSynced} estimate(s) across {$usersProcessed} user(s) (locked: {$skippedLocked}, failed: {$failedUsers}).");

            return $failedUsers > 0 ? self::FAILURE : self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}

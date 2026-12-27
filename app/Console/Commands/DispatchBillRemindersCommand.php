<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Planning\Services\BillReminderDeliveryService;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class DispatchBillRemindersCommand extends Command
{
    protected $signature = 'accountant:dispatch-bill-reminders {--dry-run : Preview eligible external reminders without sending}';

    protected $description = 'Dispatch opted-in external bill reminders when a real delivery channel is configured.';

    public function handle(BillReminderDeliveryService $delivery): int
    {
        $status = $delivery->channelStatus();
        if (! $status['email']['configured']) {
            $this->info($status['email']['reason'] ?? 'No external reminder channel is configured.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $totals = [
            'sent' => 0,
            'would_send' => 0,
            'skipped_unconfigured' => 0,
            'skipped_duplicate' => 0,
            'failed' => 0,
        ];

        User::query()
            ->select(['id', 'email', 'name', 'preferences'])
            ->chunkById(100, static function ($users) use ($delivery, $dryRun, &$totals): void {
                foreach ($users as $user) {
                    $res = $delivery->dispatchForOwner($user, $dryRun);
                    foreach ($totals as $key => $val) {
                        $totals[$key] = $val + $res[$key];
                    }
                }
            });

        Log::info('bill_reminder.dispatch.completed', [
            'dry_run' => $dryRun,
            ...$totals,
        ]);

        $this->info(sprintf(
            'Bill reminders dispatch complete (dry_run=%s): sent=%d, would_send=%d, skipped_dup=%d, failed=%d.',
            $dryRun ? 'yes' : 'no',
            $totals['sent'],
            $totals['would_send'],
            $totals['skipped_duplicate'],
            $totals['failed'],
        ));

        return self::SUCCESS;
    }
}

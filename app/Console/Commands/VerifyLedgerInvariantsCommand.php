<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Accounting\Enums\JournalStatus;
use App\Domains\Accounting\Models\JournalEntry;
use App\Support\Money\MoneyDecimal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class VerifyLedgerInvariantsCommand extends Command
{
    protected $signature = 'accountant:verify-invariants';

    protected $description = 'Verify that all posted journals are balanced and no duplicate idempotency postings exist.';

    public function handle(): int
    {
        $unbalancedCount = 0;

        JournalEntry::query()
            ->where('status', JournalStatus::Posted->value)
            ->with('lines')
            ->chunkById(100, function ($entries) use (&$unbalancedCount): void {
                foreach ($entries as $entry) {
                    $debit = MoneyDecimal::zero();
                    $credit = MoneyDecimal::zero();
                    foreach ($entry->lines as $line) {
                        $debit = $debit->plus(MoneyDecimal::of((string) $line->debit));
                        $credit = $credit->plus(MoneyDecimal::of((string) $line->credit));
                    }
                    if (! $debit->equals($credit) || ! $debit->isPositive()) {
                        $unbalancedCount++;
                        $this->error("Unbalanced posted journal #{$entry->id}: debit={$debit->toDatabaseString()}, credit={$credit->toDatabaseString()}");
                    }
                }
            });

        $duplicateKeys = DB::table('journal_entries')
            ->select('idempotency_key')
            ->whereNotNull('idempotency_key')
            ->groupBy('idempotency_key')
            ->havingRaw('COUNT(*) > 1')
            ->count();

        if ($unbalancedCount > 0 || $duplicateKeys > 0) {
            $this->error("Invariant check failed: unbalanced={$unbalancedCount}, duplicate_idempotency_keys={$duplicateKeys}");

            return self::FAILURE;
        }

        $this->info('Ledger invariants verified: 0 unbalanced posted journals, 0 duplicate idempotency keys.');

        return self::SUCCESS;
    }
}

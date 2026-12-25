<?php

declare(strict_types=1);

namespace App\Domains\Planning\Services;

use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Wires the existing recurring_bills table to counted owner transactions.
 * Issued invoices are never treated as completed payments.
 */
final class RecurringBillService
{
    /**
     * Detect recurring expenses (>= 2 occurrences) and persist suggestions in recurring_bills.
     */
    public function detectAndSync(User $owner): int
    {
        $txns = Transaction::query()
            ->with('merchant')
            ->forOwner($owner)
            ->counted()
            ->where('transaction_type', TransactionType::Expense)
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        $groups = $txns->groupBy(static fn (Transaction $t): string => mb_strtolower(trim((string) ($t->merchant?->name ?? $t->description))));
        $synced = 0;

        foreach ($groups as $group) {
            if ($group->count() < 2) {
                continue;
            }

            /** @var Transaction $first */
            $first = $group->first();
            /** @var Transaction $last */
            $last = $group->last();
            $merchantName = (string) ($last->merchant?->name ?? $last->description);

            $sum = MoneyDecimal::zero();
            foreach ($group as $item) {
                $sum = $sum->plus(MoneyDecimal::of((string) $item->amount));
            }
            $avg = bcdiv($sum->toDatabaseString(), (string) $group->count(), 2);

            $daysSpan = max(1, (int) $first->transaction_date->diffInDays($last->transaction_date));
            $intervalDays = max(1, (int) round($daysSpan / ($group->count() - 1)));
            $nextDue = CarbonImmutable::parse($last->transaction_date->toDateString())->addDays($intervalDays)->toDateString();

            $existing = DB::table('recurring_bills')
                ->where('user_id', $owner->id)
                ->whereRaw('LOWER(merchant_name) = ?', [mb_strtolower($merchantName)])
                ->first();

            if ($existing !== null) {
                DB::table('recurring_bills')->where('id', $existing->id)->update([
                    'category_id' => $last->category_id,
                    'average_amount' => $avg,
                    'currency' => $last->currency_code,
                    'interval_days' => $intervalDays,
                    'next_due_date' => $nextDue,
                    'last_seen_at' => $last->transaction_date,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('recurring_bills')->insert([
                    'user_id' => $owner->id,
                    'merchant_name' => mb_substr($merchantName, 0, 255),
                    'category_id' => $last->category_id,
                    'average_amount' => $avg,
                    'currency' => $last->currency_code,
                    'interval_days' => $intervalDays,
                    'next_due_date' => $nextDue,
                    'status' => 'suggested',
                    'last_seen_at' => $last->transaction_date,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $synced++;
        }

        return $synced;
    }

    /**
     * @return Collection<int, object>
     */
    public function upcomingForOwner(User $owner, int $days = 7): Collection
    {
        $today = now('Asia/Jakarta')->toDateString();
        $until = now('Asia/Jakarta')->addDays($days)->toDateString();

        return DB::table('recurring_bills')
            ->where('user_id', $owner->id)
            ->whereIn('status', ['suggested', 'active', 'unpaid'])
            ->whereBetween('next_due_date', [$today, $until])
            ->orderBy('next_due_date')
            ->get();
    }

    /**
     * @return Collection<int, object>
     */
    public function overdueForOwner(User $owner): Collection
    {
        $today = now('Asia/Jakarta')->toDateString();

        return DB::table('recurring_bills')
            ->where('user_id', $owner->id)
            ->whereIn('status', ['active', 'unpaid'])
            ->whereNotNull('next_due_date')
            ->where('next_due_date', '<', $today)
            ->orderBy('next_due_date')
            ->get();
    }
}

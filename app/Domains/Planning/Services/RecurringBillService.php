<?php

declare(strict_types=1);

namespace App\Domains\Planning\Services;

use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Wires the existing recurring_bills table to counted owner transactions.
 * Issued invoices are never treated as completed payments.
 */
final class RecurringBillService
{
    public const DEFAULT_REMINDER_DAYS = 14;

    /**
     * @return array{enabled: bool, days: int, channels: array{in_app: bool, email: bool, push: bool}}
     */
    public function reminderPreferences(User $owner): array
    {
        $prefs = is_array($owner->preferences) ? $owner->preferences : [];
        $enabled = array_key_exists('bill_reminders_enabled', $prefs)
            ? (bool) $prefs['bill_reminders_enabled']
            : true;
        $days = (int) ($prefs['bill_reminder_days'] ?? self::DEFAULT_REMINDER_DAYS);
        $channels = is_array($prefs['bill_reminder_channels'] ?? null)
            ? $prefs['bill_reminder_channels']
            : [];

        return [
            'enabled' => $enabled,
            'days' => max(1, min(30, $days)),
            'channels' => [
                'in_app' => array_key_exists('in_app', $channels) ? (bool) $channels['in_app'] : true,
                'email' => (bool) ($channels['email'] ?? false),
                'push' => (bool) ($channels['push'] ?? false),
            ],
        ];
    }

    /**
     * @param  array{in_app?: bool, email?: bool, push?: bool}|null  $channels
     * @return array{enabled: bool, days: int, channels: array{in_app: bool, email: bool, push: bool}}
     */
    public function updateReminderPreferences(User $owner, bool $enabled, int $days, ?array $channels = null): array
    {
        $clampedDays = max(1, min(30, $days));
        $updated = $owner->updatePreferencesAtomically(function (array $prefs) use ($enabled, $clampedDays, $channels): array {
            $existingChannels = is_array($prefs['bill_reminder_channels'] ?? null)
                ? $prefs['bill_reminder_channels']
                : [];
            $currentChannels = [
                'in_app' => array_key_exists('in_app', $existingChannels) ? (bool) $existingChannels['in_app'] : true,
                'email' => (bool) ($existingChannels['email'] ?? false),
                'push' => (bool) ($existingChannels['push'] ?? false),
            ];

            if ($channels !== null) {
                $currentChannels = [
                    'in_app' => array_key_exists('in_app', $channels) ? (bool) $channels['in_app'] : $currentChannels['in_app'],
                    'email' => array_key_exists('email', $channels) ? (bool) $channels['email'] : $currentChannels['email'],
                    'push' => array_key_exists('push', $channels) ? (bool) $channels['push'] : $currentChannels['push'],
                ];
            }

            $prefs['bill_reminders_enabled'] = $enabled;
            $prefs['bill_reminder_days'] = $clampedDays;
            $prefs['bill_reminder_channels'] = $currentChannels;

            return $prefs;
        });

        return [
            'enabled' => (bool) ($updated['bill_reminders_enabled'] ?? $enabled),
            'days' => (int) ($updated['bill_reminder_days'] ?? $clampedDays),
            'channels' => [
                'in_app' => (bool) ($updated['bill_reminder_channels']['in_app'] ?? true),
                'email' => (bool) ($updated['bill_reminder_channels']['email'] ?? false),
                'push' => (bool) ($updated['bill_reminder_channels']['push'] ?? false),
            ],
        ];
    }

    /**
     * Return active in-app reminders for the owner, respecting preferences and dismissed cycles.
     *
     * @return list<array{id: int, name: string, date: string, amount: string, currency: string, status: string, bill_status: string, origin: string, cycle_key: string}>
     */
    public function remindersForOwner(User $owner, int $limit = 5): array
    {
        $prefs = $this->reminderPreferences($owner);
        if (! $prefs['enabled']) {
            return [];
        }

        $dismissed = is_array($owner->preferences['bill_reminder_dismissed'] ?? null)
            ? $owner->preferences['bill_reminder_dismissed']
            : [];

        $mapItem = static function (object $bill, bool $isPast): array {
            $dueDate = (string) $bill->next_due_date;

            return [
                'id' => (int) $bill->id,
                'name' => (string) $bill->merchant_name,
                'date' => $dueDate,
                'amount' => (string) $bill->average_amount,
                'currency' => (string) $bill->currency,
                'status' => $isPast ? 'past_estimate' : 'upcoming_estimate',
                'bill_status' => (string) $bill->status,
                'origin' => $bill->status === 'suggested' ? 'pattern_estimate' : 'confirmed_bill',
                'cycle_key' => $bill->id.':'.$dueDate,
            ];
        };

        $items = $this->overdueForOwner($owner)
            ->map(static fn (object $bill): array => $mapItem($bill, true))
            ->concat(
                $this->upcomingForOwner($owner, $prefs['days'])
                    ->map(static fn (object $bill): array => $mapItem($bill, false))
            )
            ->filter(static fn (array $item): bool => ! array_key_exists($item['cycle_key'], $dismissed))
            ->take($limit)
            ->values()
            ->all();

        return $items;
    }

    /**
     * Dismiss a single billing cycle reminder for the owner without altering the bill record.
     */
    public function dismissReminder(User $owner, int $billId, string $dueDate): void
    {
        $bill = DB::table('recurring_bills')->where('id', $billId)->first();
        abort_if($bill === null, 404);
        abort_unless((int) $bill->user_id === $owner->id, 403);

        $owner->updatePreferencesAtomically(static function (array $prefs) use ($billId, $dueDate): array {
            $dismissed = is_array($prefs['bill_reminder_dismissed'] ?? null)
                ? $prefs['bill_reminder_dismissed']
                : [];

            $cutoff = now('Asia/Jakarta')->subDays(90);
            $pruned = [];
            foreach ($dismissed as $key => $timestamp) {
                if (! is_string($key) || ! is_string($timestamp)) {
                    continue;
                }
                try {
                    if (CarbonImmutable::parse($timestamp)->greaterThanOrEqualTo($cutoff)) {
                        $pruned[$key] = $timestamp;
                    }
                } catch (\Throwable) {
                    // Drop unparseable timestamps.
                }
            }

            $pruned[$billId.':'.$dueDate] = now('Asia/Jakarta')->toIso8601String();
            $prefs['bill_reminder_dismissed'] = $pruned;

            return $prefs;
        });
    }

    /**
     * Detect recurring expenses (>= 2 occurrences) and persist suggestions in recurring_bills.
     */
    public function detectAndSync(User $owner): int
    {
        return Cache::lock('recurring-bills-owner-'.$owner->id, 600)
            ->block(5, fn (): int => $this->syncEstimates($owner));
    }

    public function deleteHiddenPattern(User $owner, int $billId): void
    {
        Cache::lock('recurring-bills-owner-'.$owner->id, 600)->block(5, function () use ($owner, $billId): void {
            DB::transaction(static function () use ($owner, $billId): void {
                $bill = DB::table('recurring_bills')->where('user_id', $owner->id)->where('id', $billId)
                    ->whereIn('status', ['hidden_suggested', 'hidden_active', 'hidden_unpaid', 'hidden_paid', 'hidden_overdue'])
                    ->lockForUpdate()->first();
                abort_if($bill === null, 404);
                $name = mb_strtolower(trim((string) $bill->merchant_name));
                $owner->updatePreferencesAtomically(static function (array $prefs) use ($name): array {
                    $excluded = is_array($prefs['excluded_recurring_patterns'] ?? null) ? $prefs['excluded_recurring_patterns'] : [];
                    $prefs['excluded_recurring_patterns'] = array_values(array_unique([...$excluded, $name]));

                    return $prefs;
                });
                DB::table('recurring_bills')->where('user_id', $owner->id)->where('id', $billId)->delete();
            });
        });
    }

    private function syncEstimates(User $owner): int
    {
        $owner->refresh();
        $excluded = is_array($owner->preferences['excluded_recurring_patterns'] ?? null) ? $owner->preferences['excluded_recurring_patterns'] : [];
        $txns = Transaction::query()
            ->with('merchant')
            ->forOwner($owner)
            ->counted()
            ->where('transaction_type', TransactionType::Expense)
            ->whereDate('transaction_date', '<=', now('Asia/Jakarta')->toDateString())
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        $groups = $txns->groupBy(static fn (Transaction $t): string => mb_strtolower(trim((string) ($t->merchant?->name ?? $t->description))));
        $synced = 0;

        foreach ($groups as $group) {
            if ($group->count() < 2 || $group->pluck('currency_code')->unique()->count() !== 1) {
                continue;
            }

            /** @var Transaction $first */
            $first = $group->first();
            /** @var Transaction $last */
            $last = $group->last();
            $merchantName = (string) ($last->merchant?->name ?? $last->description);
            if (trim($merchantName) === '' || in_array(mb_strtolower(trim($merchantName)), $excluded, true) || $first->transaction_date->isSameDay($last->transaction_date)) {
                continue;
            }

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
                ->orderByRaw("CASE WHEN status IN ('hidden_suggested', 'hidden_active', 'hidden_unpaid', 'hidden_paid', 'hidden_overdue') THEN 0 ELSE 1 END")
                ->first();

            if ($existing !== null) {
                if (! in_array($existing->status, ['suggested', 'paid'], true)) {
                    continue;
                }
                if ($existing->status === 'paid' && (! $existing->last_seen_at || $last->transaction_date->toDateString() <= substr((string) $existing->last_seen_at, 0, 10))) {
                    continue;
                }
                DB::table('recurring_bills')->where('id', $existing->id)->where('status', $existing->status)->update([
                    'category_id' => $last->category_id,
                    'average_amount' => $avg,
                    'currency' => $last->currency_code,
                    'interval_days' => $intervalDays,
                    'next_due_date' => $nextDue,
                    'last_seen_at' => $last->transaction_date,
                    'status' => 'suggested',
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
            ->whereIn('status', ['active', 'unpaid', 'overdue'])
            ->whereNotNull('next_due_date')
            ->where('next_due_date', '<', $today)
            ->orderBy('next_due_date')
            ->get();
    }
}

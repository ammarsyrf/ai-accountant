<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Services;

use App\Domains\Accounting\Enums\JournalStatus;
use App\Domains\Accounting\Enums\PeriodStatus;
use App\Domains\Accounting\Exceptions\LedgerException;
use App\Domains\Accounting\Models\AccountingPeriod;
use App\Domains\Identity\Services\AuditLogger;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class AccountingPeriodService
{
    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    public function resolveOpenPeriodForDate(User $owner, CarbonInterface $date): AccountingPeriod
    {
        $dateString = $date->toDateString();

        $existing = AccountingPeriod::query()
            ->forOwner($owner)
            ->whereDate('start_date', '<=', $dateString)
            ->whereDate('end_date', '>=', $dateString)
            ->lockForUpdate()
            ->first();

        if ($existing instanceof AccountingPeriod) {
            if (! $existing->isOpen()) {
                throw new LedgerException("Accounting period {$existing->name} is closed for entry date {$dateString}.");
            }

            return $existing;
        }

        $start = $date->copy()->startOfMonth()->toDateString();
        $end = $date->copy()->endOfMonth()->toDateString();

        return AccountingPeriod::query()->create([
            'user_id' => $owner->id,
            'name' => $date->format('Y-m'),
            'start_date' => $start,
            'end_date' => $end,
            'status' => PeriodStatus::Open,
        ]);
    }

    public function close(AccountingPeriod $period, User $actor): AccountingPeriod
    {
        if (! $period->isOwnedBy($actor)) {
            throw new LedgerException('You do not own this accounting period.');
        }

        return DB::transaction(function () use ($period, $actor): AccountingPeriod {
            /** @var AccountingPeriod $locked */
            $locked = AccountingPeriod::query()->forOwner($actor)->whereKey($period->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen()) {
                return $locked;
            }

            $hasDrafts = $locked->journalEntries()
                ->where('status', JournalStatus::Draft->value)
                ->exists();

            if ($hasDrafts) {
                throw new LedgerException('Cannot close an accounting period that still has draft journal entries.');
            }

            $locked->forceFill([
                'status' => PeriodStatus::Closed,
                'closed_at' => now(),
            ])->save();

            $this->audit->record(
                action: 'accounting_period.closed',
                actor: $actor,
                auditable: $locked,
                newValues: ['name' => $locked->name, 'status' => $locked->status->value],
            );

            return $locked->fresh() ?? $locked;
        });
    }

    public function reopen(AccountingPeriod $period, User $actor, string $reason): AccountingPeriod
    {
        if (! $period->isOwnedBy($actor)) {
            throw new LedgerException('You do not own this accounting period.');
        }

        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new LedgerException('A reason is required to reopen a closed accounting period.');
        }

        return DB::transaction(function () use ($period, $actor, $trimmedReason): AccountingPeriod {
            /** @var AccountingPeriod $locked */
            $locked = AccountingPeriod::query()->forOwner($actor)->whereKey($period->id)->lockForUpdate()->firstOrFail();

            if ($locked->isOpen()) {
                return $locked;
            }

            $locked->forceFill([
                'status' => PeriodStatus::Open,
                'reopened_at' => now(),
            ])->save();

            $this->audit->record(
                action: 'accounting_period.reopened',
                actor: $actor,
                auditable: $locked,
                newValues: [
                    'name' => $locked->name,
                    'status' => $locked->status->value,
                    'reason' => $trimmedReason,
                ],
            );

            return $locked->fresh() ?? $locked;
        });
    }
}

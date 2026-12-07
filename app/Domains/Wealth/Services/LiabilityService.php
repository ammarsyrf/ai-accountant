<?php

declare(strict_types=1);

namespace App\Domains\Wealth\Services;

use App\Domains\Accounting\Exceptions\LedgerException;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Wealth\Enums\LiabilityStatus;
use App\Domains\Wealth\Enums\LiabilityType;
use App\Domains\Wealth\Models\Liability;
use App\Domains\Wealth\Models\LiabilitySnapshot;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Illuminate\Support\Facades\DB;

final class LiabilityService
{
    public function __construct(
        private readonly AccountingBootstrapper $accountingBootstrapper,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{
     *     name: string,
     *     liability_type: LiabilityType,
     *     original_amount: string,
     *     start_date: string,
     *     due_date?: ?string,
     *     outstanding_amount?: ?string,
     *     chart_of_account_id?: ?int,
     *     description?: ?string,
     * }  $data
     */
    public function create(User $owner, array $data): Liability
    {
        $original = MoneyDecimal::of($data['original_amount']);
        if (! $original->isPositive()) {
            throw new LedgerException('Liability original amount must be greater than zero.');
        }

        $outstanding = isset($data['outstanding_amount']) && trim((string) $data['outstanding_amount']) !== ''
            ? MoneyDecimal::of((string) $data['outstanding_amount'])
            : $original;

        if ($outstanding->isNegative()) {
            throw new LedgerException('Outstanding liability amount cannot be negative.');
        }

        return DB::transaction(function () use ($owner, $data, $original, $outstanding): Liability {
            if (! ChartOfAccount::query()->forOwner($owner)->exists()) {
                $this->accountingBootstrapper->bootstrapOwner($owner);
            }

            $type = $data['liability_type'];
            $coaId = $data['chart_of_account_id'] ?? null;

            $coa = $coaId !== null
                ? ChartOfAccount::query()->forOwner($owner)->whereKey($coaId)->first()
                : ChartOfAccount::query()->forOwner($owner)->where('code', $type->defaultCoaCode())->first();

            if (! $coa instanceof ChartOfAccount || ! $coa->is_active) {
                throw new LedgerException('Selected chart of account is invalid or inactive.');
            }

            $status = $outstanding->isZero() ? LiabilityStatus::PaidOff : LiabilityStatus::Active;

            $liability = Liability::query()->create([
                'user_id' => $owner->id,
                'chart_of_account_id' => $coa->id,
                'name' => trim($data['name']),
                'liability_type' => $type,
                'original_amount' => $original->toDatabaseString(),
                'currency_code' => (string) config('accountant.base_currency', 'IDR'),
                'start_date' => $data['start_date'],
                'due_date' => $data['due_date'] ?? null,
                'status' => $status,
                'description' => isset($data['description']) ? trim((string) $data['description']) : null,
            ]);

            LiabilitySnapshot::query()->create([
                'liability_id' => $liability->id,
                'snapshot_date' => $data['start_date'],
                'outstanding_amount' => $outstanding->toDatabaseString(),
                'currency_code' => $liability->currency_code,
                'source' => 'initial',
            ]);

            $this->audit->record(
                action: 'liability.created',
                actor: $owner,
                auditable: $liability,
                newValues: [
                    'name' => $liability->name,
                    'liability_type' => $liability->liability_type->value,
                    'original_amount' => $liability->original_amount,
                    'outstanding_amount' => $outstanding->toDatabaseString(),
                ],
            );

            return $liability->load('snapshots');
        });
    }

    /**
     * @param  array{
     *     snapshot_date: string,
     *     outstanding_amount: string,
     *     source?: ?string,
     *     notes?: ?string,
     * }  $data
     */
    public function addSnapshot(User $owner, Liability $liability, array $data): LiabilitySnapshot
    {
        if (! $liability->isOwnedBy($owner)) {
            throw new LedgerException('You do not own this liability.');
        }

        $outstanding = MoneyDecimal::of($data['outstanding_amount']);
        if ($outstanding->isNegative()) {
            throw new LedgerException('Outstanding amount cannot be negative.');
        }

        return DB::transaction(function () use ($owner, $liability, $data, $outstanding): LiabilitySnapshot {
            $snapshot = LiabilitySnapshot::query()->create([
                'liability_id' => $liability->id,
                'snapshot_date' => $data['snapshot_date'],
                'outstanding_amount' => $outstanding->toDatabaseString(),
                'currency_code' => $liability->currency_code,
                'source' => isset($data['source']) ? trim((string) $data['source']) : null,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
            ]);

            $nextStatus = $outstanding->isZero() ? LiabilityStatus::PaidOff : LiabilityStatus::Active;
            if ($liability->status !== LiabilityStatus::Closed && $liability->status !== $nextStatus) {
                $liability->forceFill(['status' => $nextStatus])->save();
            }

            $this->audit->record(
                action: 'liability.snapshot_added',
                actor: $owner,
                auditable: $liability,
                newValues: [
                    'snapshot_date' => $snapshot->snapshot_date->toDateString(),
                    'outstanding_amount' => $snapshot->outstanding_amount,
                    'status' => $liability->status->value,
                ],
            );

            return $snapshot;
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Services;

use App\Domains\Accounting\DTOs\JournalLineData;
use App\Domains\Accounting\DTOs\PostJournalData;
use App\Domains\Accounting\Enums\JournalStatus;
use App\Domains\Accounting\Exceptions\LedgerException;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Accounting\Models\JournalLine;
use App\Domains\Identity\Services\AuditLogger;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Illuminate\Support\Facades\DB;

final class LedgerPostingService
{
    public function __construct(
        private readonly AccountingPeriodService $periodService,
        private readonly AuditLogger $audit,
    ) {}

    public function post(User $owner, PostJournalData $data): JournalEntry
    {
        $idempotencyKey = trim($data->idempotencyKey);
        if ($idempotencyKey === '') {
            throw new LedgerException('Idempotency key is required for journal posting.');
        }

        $description = trim($data->description);
        if ($description === '') {
            throw new LedgerException('Journal description is required.');
        }

        $this->validateLines($data->lines);

        return DB::transaction(function () use ($owner, $data, $idempotencyKey, $description): JournalEntry {
            $existing = JournalEntry::query()
                ->forOwner($owner)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->with(['lines.account', 'period'])
                ->first();

            if ($existing instanceof JournalEntry) {
                return $existing;
            }

            $accountIds = array_values(array_unique(array_map(
                static fn (JournalLineData $line): int => $line->chartOfAccountId,
                $data->lines,
            )));

            $accounts = ChartOfAccount::query()
                ->forOwner($owner)
                ->whereIn('id', $accountIds)
                ->get()
                ->keyBy('id');

            foreach ($accountIds as $accountId) {
                $account = $accounts->get($accountId);

                if (! $account instanceof ChartOfAccount) {
                    throw new LedgerException("Chart of account {$accountId} does not exist for this owner.");
                }

                if (! $account->is_active) {
                    throw new LedgerException("Chart of account {$account->code} ({$account->name}) is inactive.");
                }
            }

            $period = $this->periodService->resolveOpenPeriodForDate($owner, $data->entryDate);
            $entryNumber = $this->nextEntryNumber($owner, (int) $data->entryDate->year);

            $entry = JournalEntry::query()->create([
                'user_id' => $owner->id,
                'accounting_period_id' => $period->id,
                'transaction_id' => $data->transactionId,
                'entry_number' => $entryNumber,
                'entry_date' => $data->entryDate->toDateString(),
                'currency_code' => strtoupper(trim($data->currencyCode)),
                'description' => $description,
                'status' => JournalStatus::Draft,
                'idempotency_key' => $idempotencyKey,
                'reversal_of_id' => $data->reversalOfId,
                'reversal_reason' => $data->reversalReason,
            ]);

            $totalDebit = MoneyDecimal::zero();

            foreach (array_values($data->lines) as $index => $line) {
                $totalDebit = $totalDebit->plus($line->debit);

                JournalLine::query()->create([
                    'journal_entry_id' => $entry->id,
                    'chart_of_account_id' => $line->chartOfAccountId,
                    'line_number' => $index + 1,
                    'debit' => $line->debit->toDatabaseString(),
                    'credit' => $line->credit->toDatabaseString(),
                    'description' => $line->description,
                ]);
            }

            $entry->forceFill([
                'status' => JournalStatus::Posted,
                'posted_at' => now(),
            ])->save();

            $this->audit->record(
                action: 'journal.posted',
                actor: $owner,
                auditable: $entry,
                newValues: [
                    'entry_number' => $entry->entry_number,
                    'entry_date' => $entry->entry_date->toDateString(),
                    'total_amount' => $totalDebit->toDatabaseString(),
                    'currency_code' => $entry->currency_code,
                    'idempotency_key' => $idempotencyKey,
                ],
            );

            return $entry->fresh(['lines.account', 'period']) ?? $entry;
        });
    }

    /**
     * @param  list<JournalLineData>  $lines
     */
    private function validateLines(array $lines): void
    {
        if (count($lines) < 2) {
            throw new LedgerException('A journal entry requires at least two lines.');
        }

        $totalDebit = MoneyDecimal::zero();
        $totalCredit = MoneyDecimal::zero();

        foreach ($lines as $index => $line) {
            $lineNo = $index + 1;

            if ($line->debit->isNegative() || $line->credit->isNegative()) {
                throw new LedgerException("Journal line {$lineNo} cannot have negative debit or credit.");
            }

            if ($line->debit->isPositive() && $line->credit->isPositive()) {
                throw new LedgerException("Journal line {$lineNo} cannot have both debit and credit greater than zero.");
            }

            if ($line->debit->isZero() && $line->credit->isZero()) {
                throw new LedgerException("Journal line {$lineNo} must have a positive debit or credit amount.");
            }

            $totalDebit = $totalDebit->plus($line->debit);
            $totalCredit = $totalCredit->plus($line->credit);
        }

        if (! $totalDebit->isPositive()) {
            throw new LedgerException('Journal entry total must be greater than zero.');
        }

        if (! $totalDebit->equals($totalCredit)) {
            throw new LedgerException(
                "Journal entry is unbalanced: debit {$totalDebit->toDatabaseString()} does not equal credit {$totalCredit->toDatabaseString()}.",
            );
        }
    }

    private function nextEntryNumber(User $owner, int $year): string
    {
        $prefix = "JE-{$year}-";

        $latest = JournalEntry::query()
            ->forOwner($owner)
            ->where('entry_number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('entry_number')
            ->value('entry_number');

        $nextSeq = 1;
        if (is_string($latest) && str_starts_with($latest, $prefix)) {
            $nextSeq = ((int) substr($latest, strlen($prefix))) + 1;
        }

        return sprintf('%s%06d', $prefix, $nextSeq);
    }
}

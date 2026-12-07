<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Services;

use App\Domains\Accounting\DTOs\JournalLineData;
use App\Domains\Accounting\DTOs\PostJournalData;
use App\Domains\Accounting\Enums\JournalStatus;
use App\Domains\Accounting\Exceptions\LedgerException;
use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Accounting\Models\JournalLine;
use App\Domains\Identity\Services\AuditLogger;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class ReversalService
{
    public function __construct(
        private readonly LedgerPostingService $postingService,
        private readonly AuditLogger $audit,
    ) {}

    public function reverse(
        User $owner,
        JournalEntry $original,
        string $reason,
        ?CarbonInterface $reversalDate = null,
        ?string $idempotencyKey = null,
    ): JournalEntry {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new LedgerException('A reversal reason is required.');
        }

        $effectiveKey = trim($idempotencyKey ?? "reversal:{$original->id}");

        return DB::transaction(function () use ($owner, $original, $trimmedReason, $reversalDate, $effectiveKey): JournalEntry {
            /** @var JournalEntry $locked */
            $locked = JournalEntry::query()
                ->forOwner($owner)
                ->whereKey($original->id)
                ->with('lines')
                ->lockForUpdate()
                ->firstOrFail();

            $existingReversal = JournalEntry::query()
                ->forOwner($owner)
                ->where('reversal_of_id', $locked->id)
                ->with(['lines.account', 'period'])
                ->first();

            if ($existingReversal instanceof JournalEntry) {
                if ($existingReversal->idempotency_key === $effectiveKey) {
                    return $existingReversal;
                }

                throw new LedgerException('Journal entry has already been reversed.');
            }

            if ($locked->status !== JournalStatus::Posted) {
                throw new LedgerException('Only posted journal entries can be reversed.');
            }

            $reversedLines = $locked->lines->map(
                static fn (JournalLine $line): JournalLineData => new JournalLineData(
                    chartOfAccountId: $line->chart_of_account_id,
                    debit: MoneyDecimal::of((string) $line->credit),
                    credit: MoneyDecimal::of((string) $line->debit),
                    description: $line->description,
                ),
            )->values()->all();

            $reversalEntry = $this->postingService->post(
                $owner,
                new PostJournalData(
                    entryDate: $reversalDate ?? $locked->entry_date,
                    description: "Reversal of {$locked->entry_number}: {$trimmedReason}",
                    idempotencyKey: $effectiveKey,
                    lines: $reversedLines,
                    currencyCode: $locked->currency_code,
                    reversalOfId: $locked->id,
                    reversalReason: $trimmedReason,
                ),
            );

            $locked->markAsReversed(now());

            $this->audit->record(
                action: 'journal.reversed',
                actor: $owner,
                auditable: $locked,
                oldValues: ['status' => JournalStatus::Posted->value],
                newValues: [
                    'status' => JournalStatus::Reversed->value,
                    'reversal_entry_id' => $reversalEntry->id,
                    'reversal_entry_number' => $reversalEntry->entry_number,
                    'reason' => $trimmedReason,
                ],
            );

            return $reversalEntry;
        });
    }
}

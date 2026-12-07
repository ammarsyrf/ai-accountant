<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Services;

use App\Domains\Accounting\DTOs\JournalLineData;
use App\Domains\Accounting\DTOs\PostJournalData;
use App\Domains\Accounting\Exceptions\LedgerException;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Accounting\Services\LedgerPostingService;
use App\Domains\Accounting\Services\ReversalService;
use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Transactions\Enums\CategoryType;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Category;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class TransactionPostingService
{
    public function __construct(
        private readonly LedgerPostingService $postingService,
        private readonly ReversalService $reversalService,
        private readonly AuditLogger $audit,
    ) {}

    public function post(User $owner, Transaction $transaction): Transaction
    {
        return DB::transaction(function () use ($owner, $transaction): Transaction {
            /** @var Transaction $locked */
            $locked = Transaction::query()
                ->forOwner($owner)
                ->whereKey($transaction->id)
                ->with(['financialAccount.chartOfAccount', 'destinationFinancialAccount.chartOfAccount', 'category.chartOfAccount'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === TransactionStatus::Posted) {
                return $locked->load(['sources', 'journalEntries.lines.account']);
            }

            if (! in_array($locked->status, [TransactionStatus::Confirmed, TransactionStatus::Candidate], true)) {
                throw new LedgerException("Transaction with status {$locked->status->value} cannot be posted.");
            }

            $amount = MoneyDecimal::of((string) $locked->amount);
            if (! $amount->isPositive()) {
                throw new LedgerException('Transaction amount must be positive.');
            }

            $sourceAccount = $locked->financialAccount;
            if (! $sourceAccount instanceof FinancialAccount || ! $sourceAccount->isOwnedBy($owner)) {
                throw new LedgerException('Transaction requires a valid owner financial account before posting.');
            }

            $lines = $this->buildLines($owner, $locked, $sourceAccount, $amount);

            $this->postingService->post(
                $owner,
                new PostJournalData(
                    entryDate: CarbonImmutable::parse($locked->transaction_date->toDateString(), 'UTC')->startOfDay(),
                    description: $locked->description,
                    idempotencyKey: "txn:{$locked->id}",
                    lines: $lines,
                    currencyCode: $locked->currency_code,
                    transactionId: $locked->id,
                ),
            );

            $locked->forceFill(['status' => TransactionStatus::Posted])->save();

            $this->audit->record(
                action: 'transaction.posted',
                actor: $owner,
                auditable: $locked,
                newValues: [
                    'transaction_type' => $locked->transaction_type->value,
                    'amount' => $locked->amount,
                    'status' => TransactionStatus::Posted->value,
                ],
            );

            return $locked->fresh(['financialAccount', 'destinationFinancialAccount', 'category', 'merchant', 'sources', 'journalEntries.lines.account']) ?? $locked;
        });
    }

    public function reverse(User $owner, Transaction $transaction, string $reason): Transaction
    {
        return DB::transaction(function () use ($owner, $transaction, $reason): Transaction {
            /** @var Transaction $locked */
            $locked = Transaction::query()
                ->forOwner($owner)
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== TransactionStatus::Posted) {
                throw new LedgerException('Only posted transactions can be reversed.');
            }

            /** @var JournalEntry $postedJournal */
            $postedJournal = JournalEntry::query()
                ->forOwner($owner)
                ->where('transaction_id', $locked->id)
                ->whereNull('reversal_of_id')
                ->firstOrFail();

            $this->reversalService->reverse($owner, $postedJournal, $reason);

            $locked->forceFill(['status' => TransactionStatus::Reversed])->save();

            $this->audit->record(
                action: 'transaction.reversed',
                actor: $owner,
                auditable: $locked,
                oldValues: ['status' => TransactionStatus::Posted->value],
                newValues: ['status' => TransactionStatus::Reversed->value, 'reason' => trim($reason)],
            );

            return $locked->fresh(['financialAccount', 'destinationFinancialAccount', 'category', 'merchant', 'sources', 'journalEntries.lines.account']) ?? $locked;
        });
    }

    /**
     * @return list<JournalLineData>
     */
    private function buildLines(
        User $owner,
        Transaction $transaction,
        FinancialAccount $sourceAccount,
        MoneyDecimal $amount,
    ): array {
        $sourceCoaId = $sourceAccount->chart_of_account_id;

        if ($transaction->transaction_type === TransactionType::Transfer) {
            $dest = $transaction->destinationFinancialAccount;
            if (! $dest instanceof FinancialAccount || ! $dest->isOwnedBy($owner)) {
                throw new LedgerException('Transfer requires a valid destination financial account.');
            }

            if ($dest->id === $sourceAccount->id) {
                throw new LedgerException('Source and destination accounts must be different for a transfer.');
            }

            return [
                new JournalLineData($dest->chart_of_account_id, $amount, MoneyDecimal::zero(), $transaction->description),
                new JournalLineData($sourceCoaId, MoneyDecimal::zero(), $amount, $transaction->description),
            ];
        }

        $counterpartCoaId = $this->resolveCounterpartCoaId($owner, $transaction);

        return match ($transaction->transaction_type) {
            TransactionType::Income, TransactionType::Refund => [
                new JournalLineData($sourceCoaId, $amount, MoneyDecimal::zero(), $transaction->description),
                new JournalLineData($counterpartCoaId, MoneyDecimal::zero(), $amount, $transaction->description),
            ],
            TransactionType::Adjustment => $transaction->category?->category_type === CategoryType::Income
                ? [
                    new JournalLineData($sourceCoaId, $amount, MoneyDecimal::zero(), $transaction->description),
                    new JournalLineData($counterpartCoaId, MoneyDecimal::zero(), $amount, $transaction->description),
                ]
                : [
                    new JournalLineData($counterpartCoaId, $amount, MoneyDecimal::zero(), $transaction->description),
                    new JournalLineData($sourceCoaId, MoneyDecimal::zero(), $amount, $transaction->description),
                ],
            TransactionType::Expense,
            TransactionType::Fee,
            TransactionType::AssetPurchase,
            TransactionType::LiabilityPayment,
            TransactionType::Investment => [
                new JournalLineData($counterpartCoaId, $amount, MoneyDecimal::zero(), $transaction->description),
                new JournalLineData($sourceCoaId, MoneyDecimal::zero(), $amount, $transaction->description),
            ],
        };
    }

    private function resolveCounterpartCoaId(User $owner, Transaction $transaction): int
    {
        $category = $transaction->category;
        if ($category instanceof Category && $category->chart_of_account_id !== null) {
            return $category->chart_of_account_id;
        }

        $fallbackCode = match ($transaction->transaction_type) {
            TransactionType::Income => '4900',
            TransactionType::Fee => '5500',
            TransactionType::AssetPurchase => '1500',
            TransactionType::LiabilityPayment => '2120',
            TransactionType::Investment => '1300',
            TransactionType::Expense, TransactionType::Refund, TransactionType::Adjustment => '5900',
            TransactionType::Transfer => throw new LedgerException('Transfers do not use a category counterpart.'),
        };

        $coa = ChartOfAccount::query()->forOwner($owner)->where('code', $fallbackCode)->first();
        if (! $coa instanceof ChartOfAccount) {
            throw new LedgerException("Default chart of account {$fallbackCode} is missing.");
        }

        return $coa->id;
    }
}

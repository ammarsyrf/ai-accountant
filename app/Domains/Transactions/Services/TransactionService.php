<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Services;

use App\Domains\Accounting\Exceptions\LedgerException;
use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Category;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Models\Merchant;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Models\TransactionSource;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TransactionService
{
    public function __construct(
        private readonly TransactionPostingService $postingService,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{
     *     transaction_type: TransactionType,
     *     transaction_date: string,
     *     description: string,
     *     amount: string,
     *     financial_account_id?: ?int,
     *     destination_financial_account_id?: ?int,
     *     category_id?: ?int,
     *     merchant_name?: ?string,
     *     external_reference?: ?string,
     *     notes?: ?string,
     *     status?: ?TransactionStatus,
     *     auto_post?: bool,
     *     source_type?: ?string,
     *     source_reference?: ?string,
     * }  $data
     */
    public function createManual(User $owner, array $data): Transaction
    {
        $amount = MoneyDecimal::of($data['amount']);
        if (! $amount->isPositive()) {
            throw new LedgerException('Transaction amount must be greater than zero.');
        }

        $transaction = DB::transaction(function () use ($owner, $data, $amount): Transaction {
            $type = $data['transaction_type'];
            $sourceAccount = $this->resolveOwnedAccount($owner, $data['financial_account_id'] ?? null);
            $destAccount = $this->resolveOwnedAccount($owner, $data['destination_financial_account_id'] ?? null);

            $isEmailTransfer = $type === TransactionType::Transfer
                && ($data['source_type'] ?? null) === 'email_message'
                && ! $sourceAccount instanceof FinancialAccount
                && ! $destAccount instanceof FinancialAccount;

            if ($type === TransactionType::Transfer && ! $isEmailTransfer) {
                if (! $sourceAccount instanceof FinancialAccount || ! $destAccount instanceof FinancialAccount) {
                    throw new LedgerException('Transfers require both source and destination financial accounts.');
                }
                if ($sourceAccount->id === $destAccount->id) {
                    throw new LedgerException('Source and destination accounts must be different.');
                }
            }

            $category = $this->resolveOwnedCategory($owner, $data['category_id'] ?? null);
            $merchant = $this->resolveOrCreateMerchant($owner, $data['merchant_name'] ?? null, $category?->id);

            $status = $data['status'] ?? TransactionStatus::Confirmed;
            if (! in_array($status, [TransactionStatus::Candidate, TransactionStatus::Confirmed], true)) {
                $status = TransactionStatus::Confirmed;
            }

            $txn = Transaction::query()->create([
                'user_id' => $owner->id,
                'financial_account_id' => $sourceAccount?->id,
                'destination_financial_account_id' => $type === TransactionType::Transfer ? $destAccount?->id : null,
                'category_id' => $type === TransactionType::Transfer ? null : $category?->id,
                'merchant_id' => $merchant?->id,
                'transaction_type' => $type,
                'transaction_date' => $data['transaction_date'],
                'description' => trim($data['description']),
                'amount' => $amount->toDatabaseString(),
                'currency_code' => (string) config('accountant.base_currency', 'IDR'),
                'status' => $status,
                'external_reference' => isset($data['external_reference']) ? trim((string) $data['external_reference']) : null,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
            ]);

            TransactionSource::query()->create([
                'transaction_id' => $txn->id,
                'source_type' => $data['source_type'] ?? 'manual',
                'source_id' => null,
                'source_reference' => $data['source_reference'] ?? ($txn->external_reference ?: "manual:{$txn->id}"),
                'evidence_type' => 'primary',
                'linked_at' => now(),
            ]);

            return $txn;
        });

        if (($data['auto_post'] ?? false) === true) {
            return $this->postingService->post($owner, $transaction);
        }

        return $transaction->load(['financialAccount', 'destinationFinancialAccount', 'category', 'merchant', 'sources', 'journalEntries']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateUnposted(User $owner, Transaction $transaction, array $data): Transaction
    {
        return DB::transaction(function () use ($owner, $transaction, $data): Transaction {
            /** @var Transaction $locked */
            $locked = Transaction::query()->forOwner($owner)->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, [TransactionStatus::Posted, TransactionStatus::Reversed], true)) {
                throw new LedgerException('Posted or reversed transactions cannot be edited; use reversal instead.');
            }

            if (isset($data['amount'])) {
                $amount = MoneyDecimal::of((string) $data['amount']);
                if (! $amount->isPositive()) {
                    throw new LedgerException('Transaction amount must be greater than zero.');
                }
                $locked->amount = $amount->toDatabaseString();
            }

            if (array_key_exists('financial_account_id', $data)) {
                $locked->financial_account_id = $this->resolveOwnedAccount($owner, $data['financial_account_id'])?->id;
            }

            if (array_key_exists('destination_financial_account_id', $data)) {
                $locked->destination_financial_account_id = $this->resolveOwnedAccount($owner, $data['destination_financial_account_id'])?->id;
            }

            if (array_key_exists('category_id', $data)) {
                $locked->category_id = $this->resolveOwnedCategory($owner, $data['category_id'])?->id;
            }

            foreach (['transaction_date', 'description', 'notes', 'external_reference'] as $field) {
                if (array_key_exists($field, $data)) {
                    $locked->{$field} = $data[$field];
                }
            }

            $locked->save();

            return $locked->fresh(['financialAccount', 'destinationFinancialAccount', 'category', 'merchant', 'sources', 'journalEntries']) ?? $locked;
        });
    }

    public function delete(User $owner, Transaction $transaction): void
    {
        DB::transaction(function () use ($owner, $transaction): void {
            /** @var Transaction $locked */
            $locked = Transaction::query()->forOwner($owner)->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === TransactionStatus::Reversed) {
                throw new LedgerException('Reversed transactions cannot be deleted.');
            }

            $locked->delete();
        });
    }

    public function confirm(User $owner, Transaction $transaction): Transaction
    {
        return DB::transaction(function () use ($owner, $transaction): Transaction {
            /** @var Transaction $locked */
            $locked = Transaction::query()->forOwner($owner)->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === TransactionStatus::Confirmed) {
                return $locked;
            }

            if ($locked->status !== TransactionStatus::Candidate) {
                throw new LedgerException("Cannot confirm transaction with status {$locked->status->value}.");
            }

            $locked->forceFill(['status' => TransactionStatus::Confirmed])->save();
            $this->audit->record('transaction.confirmed', actor: $owner, auditable: $locked);

            return $locked->fresh(['financialAccount', 'destinationFinancialAccount', 'category', 'merchant', 'sources', 'journalEntries']) ?? $locked;
        });
    }

    public function exclude(User $owner, Transaction $transaction): Transaction
    {
        return DB::transaction(function () use ($owner, $transaction): Transaction {
            /** @var Transaction $locked */
            $locked = Transaction::query()->forOwner($owner)->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, [TransactionStatus::Posted, TransactionStatus::Reversed], true)) {
                throw new LedgerException('Posted or reversed transactions cannot be excluded; reverse instead.');
            }

            $locked->forceFill(['status' => TransactionStatus::Excluded])->save();
            $this->audit->record('transaction.excluded', actor: $owner, auditable: $locked);

            return $locked->fresh(['financialAccount', 'destinationFinancialAccount', 'category', 'merchant', 'sources', 'journalEntries']) ?? $locked;
        });
    }

    private function resolveOwnedAccount(User $owner, ?int $accountId): ?FinancialAccount
    {
        if ($accountId === null) {
            return null;
        }

        $account = FinancialAccount::query()->forOwner($owner)->whereKey($accountId)->first();
        if (! $account instanceof FinancialAccount) {
            throw new LedgerException("Financial account {$accountId} does not exist for this owner.");
        }

        return $account;
    }

    private function resolveOwnedCategory(User $owner, ?int $categoryId): ?Category
    {
        if ($categoryId === null) {
            return null;
        }

        $category = Category::query()->forOwner($owner)->whereKey($categoryId)->first();
        if (! $category instanceof Category) {
            throw new LedgerException("Category {$categoryId} does not exist for this owner.");
        }

        return $category;
    }

    private function resolveOrCreateMerchant(User $owner, ?string $rawName, ?int $defaultCategoryId): ?Merchant
    {
        if ($rawName === null || trim($rawName) === '') {
            return null;
        }

        $cleanName = trim($rawName);
        $normalized = Str::lower((string) preg_replace('/\s+/', ' ', $cleanName));

        return Merchant::query()->firstOrCreate(
            ['user_id' => $owner->id, 'normalized_name' => $normalized],
            ['name' => $cleanName, 'default_category_id' => $defaultCategoryId],
        );
    }
}

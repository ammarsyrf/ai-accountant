<?php

declare(strict_types=1);

namespace App\Domains\Reconciliation\Services;

use App\Domains\Accounting\Exceptions\LedgerException;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\AI\Models\ExtractionItem;
use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Ingestion\Services\EmailCategoryResolver;
use App\Domains\Reconciliation\Enums\ReconciliationMatchStatus;
use App\Domains\Reconciliation\Enums\ReconciliationMatchType;
use App\Domains\Reconciliation\Models\ReconciliationMatch;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ReconciliationService
{
    public function __construct(
        private readonly DeduplicationService $deduplication,
        private readonly TransactionService $transactions,
        private readonly AuditLogger $audit,
        private readonly EmailCategoryResolver $categories,
    ) {}

    public function evaluateExtractionItem(
        User $owner,
        ExtractionItem $item,
        ?int $financialAccountId = null,
        ?Request $request = null,
        bool $untrustedSource = false,
    ): ReconciliationMatch {
        if ($item->user_id !== $owner->id) {
            throw new LedgerException('Extraction item does not belong to you.');
        }

        $existing = ReconciliationMatch::query()
            ->where('extraction_item_id', $item->id)
            ->first();

        if ($existing instanceof ReconciliationMatch) {
            return $existing;
        }

        return DB::transaction(function () use ($owner, $item, $financialAccountId, $request, $untrustedSource): ReconciliationMatch {
            $exactMatches = $this->deduplication->findExactDuplicates($owner, $item);

            if ($exactMatches->count() === 1) {
                /** @var Transaction $target */
                $target = $exactMatches->first();
                $this->deduplication->attachEvidence($target, $item);

                $match = ReconciliationMatch::query()->create([
                    'user_id' => $owner->id,
                    'extraction_item_id' => $item->id,
                    'matched_transaction_id' => $target->id,
                    'match_type' => ReconciliationMatchType::ExactDuplicate,
                    'status' => ReconciliationMatchStatus::AutoMatched,
                    'confidence' => '1.0000',
                    'reason' => 'Exact reference, source, or document checksum matched existing transaction.',
                    'resolved_at' => now(),
                ]);

                $this->audit->record(
                    action: 'reconciliation.auto_deduplicated',
                    actor: $owner,
                    auditable: $match,
                    newValues: ['matched_transaction_id' => $target->id],
                    request: $request,
                );

                return $match;
            }

            if ($exactMatches->count() > 1) {
                return ReconciliationMatch::query()->create([
                    'user_id' => $owner->id,
                    'extraction_item_id' => $item->id,
                    'match_type' => ReconciliationMatchType::AmbiguousReference,
                    'status' => ReconciliationMatchStatus::NeedsReview,
                    'confidence' => '0.5000',
                    'reason' => 'Multiple existing transactions match the same reference or checksum.',
                    'candidate_transaction_ids' => $exactMatches->pluck('id')->values()->all(),
                ]);
            }

            $fuzzyMatches = $this->deduplication->findFuzzyCandidates($owner, $item);
            if ($fuzzyMatches->isNotEmpty()) {
                return ReconciliationMatch::query()->create([
                    'user_id' => $owner->id,
                    'extraction_item_id' => $item->id,
                    'matched_transaction_id' => $fuzzyMatches->first()?->id,
                    'match_type' => ReconciliationMatchType::FuzzySimilarity,
                    'status' => ReconciliationMatchStatus::NeedsReview,
                    'confidence' => '0.7500',
                    'reason' => 'Similar amount, currency, and date window matched; review required before creating or merging.',
                    'candidate_transaction_ids' => $fuzzyMatches->pluck('id')->values()->all(),
                ]);
            }

            if ($untrustedSource) {
                return ReconciliationMatch::query()->create([
                    'user_id' => $owner->id,
                    'extraction_item_id' => $item->id,
                    'match_type' => ReconciliationMatchType::AmbiguousReference,
                    'status' => ReconciliationMatchStatus::NeedsReview,
                    'confidence' => '0.4000',
                    'reason' => 'Sender/provider is not yet trusted; owner review required before creating a counted transaction.',
                ]);
            }

            if ((bool) ($item->raw_item_json['_currency_ambiguous'] ?? false)) {
                return ReconciliationMatch::query()->create([
                    'user_id' => $owner->id,
                    'extraction_item_id' => $item->id,
                    'match_type' => ReconciliationMatchType::AmbiguousReference,
                    'status' => ReconciliationMatchStatus::NeedsReview,
                    'confidence' => '0.5000',
                    'reason' => 'Ambiguous currency symbol requires human confirmation before creating a transaction.',
                ]);
            }

            $candidateTxn = $this->createCandidateTransaction($owner, $item, $financialAccountId);

            return ReconciliationMatch::query()->create([
                'user_id' => $owner->id,
                'extraction_item_id' => $item->id,
                'matched_transaction_id' => $candidateTxn->id,
                'match_type' => ReconciliationMatchType::NewCandidate,
                'status' => ReconciliationMatchStatus::Resolved,
                'confidence' => $item->confidence !== null ? (string) $item->confidence : null,
                'reason' => 'No duplicate or competing candidate found; created unposted candidate transaction.',
                'resolved_at' => now(),
            ]);
        });
    }

    public function approveMatch(
        User $owner,
        ReconciliationMatch $match,
        int $targetTransactionId,
        ?Request $request = null,
    ): ReconciliationMatch {
        if (! $match->isOwnedBy($owner)) {
            throw new LedgerException('You do not own this reconciliation match.');
        }

        if ($match->status !== ReconciliationMatchStatus::NeedsReview) {
            throw new LedgerException('Only matches needing review can be approved.');
        }

        $target = Transaction::query()
            ->forOwner($owner)
            ->find($targetTransactionId);

        if (! $target instanceof Transaction) {
            throw new LedgerException('Target transaction not found.');
        }

        return DB::transaction(function () use ($owner, $match, $target, $request): ReconciliationMatch {
            if ($match->extractionItem !== null) {
                $this->deduplication->attachEvidence($target, $match->extractionItem);
            }

            $match->forceFill([
                'matched_transaction_id' => $target->id,
                'status' => ReconciliationMatchStatus::Approved,
                'resolved_at' => now(),
            ])->save();

            $this->audit->record(
                action: 'reconciliation.match_approved',
                actor: $owner,
                auditable: $match,
                newValues: ['matched_transaction_id' => $target->id],
                request: $request,
            );

            return $match->fresh() ?? $match;
        });
    }

    public function createNewFromMatch(
        User $owner,
        ReconciliationMatch $match,
        ?int $financialAccountId = null,
        ?Request $request = null,
    ): ReconciliationMatch {
        if (! $match->isOwnedBy($owner)) {
            throw new LedgerException('You do not own this reconciliation match.');
        }

        if ($match->status !== ReconciliationMatchStatus::NeedsReview || $match->extractionItem === null) {
            throw new LedgerException('Only reviewable extraction matches can create a new candidate transaction.');
        }

        return DB::transaction(function () use ($owner, $match, $financialAccountId, $request): ReconciliationMatch {
            $txn = $this->createCandidateTransaction($owner, $match->extractionItem, $financialAccountId);

            $match->forceFill([
                'matched_transaction_id' => $txn->id,
                'status' => ReconciliationMatchStatus::Resolved,
                'resolved_at' => now(),
            ])->save();

            $this->audit->record(
                action: 'reconciliation.candidate_created',
                actor: $owner,
                auditable: $match,
                newValues: ['matched_transaction_id' => $txn->id],
                request: $request,
            );

            return $match->fresh() ?? $match;
        });
    }

    public function rejectMatch(
        User $owner,
        ReconciliationMatch $match,
        ?Request $request = null,
    ): ReconciliationMatch {
        if (! $match->isOwnedBy($owner)) {
            throw new LedgerException('You do not own this reconciliation match.');
        }

        if ($match->status !== ReconciliationMatchStatus::NeedsReview) {
            throw new LedgerException('Only matches needing review can be rejected.');
        }

        $match->forceFill([
            'status' => ReconciliationMatchStatus::Rejected,
            'resolved_at' => now(),
        ])->save();

        $this->audit->record(
            action: 'reconciliation.match_rejected',
            actor: $owner,
            auditable: $match,
            newValues: ['status' => ReconciliationMatchStatus::Rejected->value],
            request: $request,
        );

        return $match->fresh() ?? $match;
    }

    /**
     * Email-sourced transactions are created as Confirmed so they count toward
     * dashboard totals straight away; a ledger posting stays optional.
     */
    private function createCandidateTransaction(
        User $owner,
        ExtractionItem $item,
        ?int $financialAccountId,
    ): Transaction {
        $type = TransactionType::tryFrom($item->transaction_type) ?? TransactionType::Expense;
        $date = $item->transaction_date?->toDateString() ?? now()->utc()->toDateString();
        $amount = $item->amount !== null ? (string) $item->amount : '0.00';

        $description = $item->description ?? ($item->merchant ? "Extracted: {$item->merchant}" : 'Extracted candidate');
        $resolvedAccountId = $this->resolveAccountId($owner, $item, $financialAccountId);
        $destinationAccountId = null;

        if ($type === TransactionType::Transfer && $resolvedAccountId !== null) {
            [$resolvedAccountId, $destinationAccountId] = $this->resolvePocketTransferAccounts(
                $owner,
                $resolvedAccountId,
                $description,
            );
        }

        $txn = $this->transactions->createManual($owner, [
            'transaction_type' => $type,
            'transaction_date' => $date,
            'description' => $description,
            'amount' => $amount,
            'financial_account_id' => $resolvedAccountId,
            'destination_financial_account_id' => $destinationAccountId,
            'category_id' => $this->categories->resolve($owner, $type, $item->merchant, $item->suggested_category, $item->description),
            'merchant_name' => $item->merchant,
            'external_reference' => $item->reference,
            'status' => TransactionStatus::Confirmed,
            'auto_post' => false,
            'source_type' => 'email_message',
        ]);

        $this->deduplication->attachEvidence($txn, $item);

        return $txn;
    }

    /**
     * Auto-create Savings sub-accounts for pocket transfers ("Pindah ke Poket Jajan" /
     * "Tarik dari Poket Duit Dingin") so each pocket tracks in/out accurately without
     * ever counting internal transfers as income or expense.
     *
     * @return array{0: int, 1: ?int}
     */
    private function resolvePocketTransferAccounts(User $owner, int $bankAccountId, string $description): array
    {
        $isMoveIn = preg_match('/^pindah\s+ke\s+(?:poket|pocket|kantong)\s+(.+)$/iu', trim($description), $mIn) === 1;
        $isWithdraw = ! $isMoveIn && preg_match('/^tarik\s+dari\s+(?:poket|pocket|kantong)\s+(.+)$/iu', trim($description), $mOut) === 1;

        if (! $isMoveIn && ! $isWithdraw) {
            return [$bankAccountId, null];
        }

        $rawPocket = trim($isMoveIn ? $mIn[1] : $mOut[1]);
        if ($rawPocket === '') {
            return [$bankAccountId, null];
        }

        $bankAccount = FinancialAccount::query()->forOwner($owner)->find($bankAccountId);
        if (! $bankAccount instanceof FinancialAccount) {
            return [$bankAccountId, null];
        }

        $pocketName = $bankAccount->name.' - Poket '.$rawPocket;
        $pocketAccount = FinancialAccount::query()
            ->forOwner($owner)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($pocketName)])
            ->first();

        if (! $pocketAccount instanceof FinancialAccount) {
            $savingsCoaId = ChartOfAccount::query()
                ->forOwner($owner)
                ->where('code', FinancialAccountType::Savings->defaultCoaCode())
                ->value('id');

            if ($savingsCoaId === null) {
                app(AccountingBootstrapper::class)->bootstrapOwner($owner);
                $savingsCoaId = ChartOfAccount::query()
                    ->forOwner($owner)
                    ->where('code', FinancialAccountType::Savings->defaultCoaCode())
                    ->value('id');
            }

            if ($savingsCoaId === null) {
                return [$bankAccountId, null];
            }

            $pocketAccount = FinancialAccount::query()->create([
                'user_id' => $owner->id,
                'chart_of_account_id' => $savingsCoaId,
                'name' => $pocketName,
                'institution' => $bankAccount->institution,
                'account_type' => FinancialAccountType::Savings,
                'currency_code' => $bankAccount->currency_code,
                'opening_balance' => '0.00',
                'opening_balance_date' => now()->toDateString(),
                'is_active' => true,
            ]);
        }

        return $isMoveIn
            ? [$bankAccount->id, $pocketAccount->id]
            : [$pocketAccount->id, $bankAccount->id];
    }

    /** Match payment_method hints (e.g. BCA, myBCA, Jago) to an existing owner account. */
    private function resolveAccountId(User $owner, ExtractionItem $item, ?int $explicitId): ?int
    {
        if ($explicitId !== null) {
            return $explicitId;
        }

        $hint = strtolower(trim((string) ($item->raw_item_json['payment_method'] ?? '')));
        if ($hint === '') {
            return null;
        }

        $needle = match (true) {
            str_contains($hint, 'bca') => 'bca',
            str_contains($hint, 'jago') => 'jago',
            str_contains($hint, 'gopay') || str_contains($hint, 'go-pay') => 'gopay',
            str_contains($hint, 'seabank') => 'seabank',
            str_contains($hint, 'krom') => 'krom',
            str_contains($hint, 'kredivo') || str_contains($hint, 'card') => 'kredivo',
            str_contains($hint, 'bibit') => 'bibit',
            str_contains($hint, 'ajaib') => 'ajaib',
            default => $hint,
        };

        $accounts = FinancialAccount::query()->forOwner($owner)->get(['id', 'name', 'institution']);
        foreach ($accounts as $account) {
            $haystack = strtolower($account->name.' '.($account->institution ?? ''));
            if (str_contains($haystack, $needle)) {
                return $account->id;
            }
        }

        return null;
    }
}

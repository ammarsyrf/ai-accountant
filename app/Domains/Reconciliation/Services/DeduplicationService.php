<?php

declare(strict_types=1);

namespace App\Domains\Reconciliation\Services;

use App\Domains\AI\Models\ExtractionItem;
use App\Domains\Documents\Models\Document;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Models\TransactionSource;
use App\Models\User;
use Illuminate\Support\Collection;

final class DeduplicationService
{
    /**
     * @return Collection<int, Transaction>
     */
    public function findExactDuplicates(User $owner, ExtractionItem $item): Collection
    {
        $item->loadMissing('extractionResult.document');
        $result = $item->extractionResult;

        $matchedIds = collect();

        // Priority 1 & 2: External / invoice / order reference match
        if ($item->reference !== null && $item->reference !== '') {
            $refTxnIds = Transaction::query()
                ->forOwner($owner)
                ->where('status', '!=', TransactionStatus::Excluded)
                ->where('external_reference', $item->reference)
                ->pluck('id');

            $sourceRefTxnIds = TransactionSource::query()
                ->where('source_reference', $item->reference)
                ->whereHas('transaction', fn ($q) => $q->where('user_id', $owner->id)->where('status', '!=', TransactionStatus::Excluded))
                ->pluck('transaction_id');

            $matchedIds = $matchedIds->merge($refTxnIds)->merge($sourceRefTxnIds);
        }

        // Priority 3a: Exact ExtractionItem identity (safe retry idempotency).
        $itemSourceTxnIds = TransactionSource::query()
            ->where('source_type', 'extraction_item')
            ->where('source_id', $item->id)
            ->whereHas('transaction', fn ($q) => $q->where('user_id', $owner->id)->where('status', '!=', TransactionStatus::Excluded))
            ->pluck('transaction_id');
        $matchedIds = $matchedIds->merge($itemSourceTxnIds);

        // Priority 3b & 4: Source-level identity (source_message_id / document checksum)
        // MUST also match item-level attributes so multiple legitimate transactions inside
        // a single email or multi-row PDF statement are NEVER collapsed into transaction #1.
        $sameSourceTxnIds = collect();

        if ($result?->source_message_id !== null) {
            $msgTxnIds = TransactionSource::query()
                ->where('source_type', 'source_message')
                ->where('source_id', $result->source_message_id)
                ->whereHas('transaction', fn ($q) => $q->where('user_id', $owner->id)->where('status', '!=', TransactionStatus::Excluded))
                ->pluck('transaction_id');
            $sameSourceTxnIds = $sameSourceTxnIds->merge($msgTxnIds);
        }

        $checksum = $result?->document?->checksum_sha256;
        if (is_string($checksum) && $checksum !== '') {
            $sameChecksumDocIds = Document::query()
                ->forOwner($owner)
                ->where('checksum_sha256', $checksum)
                ->pluck('id');

            if ($sameChecksumDocIds->isNotEmpty()) {
                $docTxnIds = TransactionSource::query()
                    ->where('source_type', 'document')
                    ->whereIn('source_id', $sameChecksumDocIds->all())
                    ->whereHas('transaction', fn ($q) => $q->where('user_id', $owner->id)->where('status', '!=', TransactionStatus::Excluded))
                    ->pluck('transaction_id');
                $sameSourceTxnIds = $sameSourceTxnIds->merge($docTxnIds);
            }
        }

        $sameSourceUniqueIds = $sameSourceTxnIds->unique()->values()->all();
        if ($sameSourceUniqueIds !== [] && $item->amount !== null) {
            $candidates = Transaction::query()
                ->forOwner($owner)
                ->whereIn('id', $sameSourceUniqueIds)
                ->where('amount', (string) $item->amount)
                ->where('currency_code', $item->currency)
                ->get();

            $itemRef = trim((string) ($item->reference ?? ''));
            $itemDate = $item->transaction_date?->toDateString();
            $itemDesc = strtolower(trim((string) ($item->description ?? '')));
            $itemBalance = $item->raw_item_json['balance_after'] ?? null;

            foreach ($candidates as $candidate) {
                if (! $this->sameSourceCandidateMatchesItem($candidate, $itemRef, $itemDate, $itemDesc, $item->transaction_type, $itemBalance)) {
                    continue;
                }
                $matchedIds->push($candidate->id);
            }
        }

        $uniqueIds = $matchedIds->unique()->values()->all();
        if ($uniqueIds === []) {
            return collect();
        }

        return Transaction::query()
            ->forOwner($owner)
            ->whereIn('id', $uniqueIds)
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  list<int>  $excludeIds
     * @return Collection<int, Transaction>
     */
    public function findFuzzyCandidates(User $owner, ExtractionItem $item, array $excludeIds = []): Collection
    {
        if ($item->amount === null) {
            return collect();
        }

        $query = Transaction::query()
            ->forOwner($owner)
            ->where('status', '!=', TransactionStatus::Excluded)
            ->where('amount', (string) $item->amount)
            ->where('currency_code', $item->currency);

        if ($excludeIds !== []) {
            $query->whereNotIn('id', $excludeIds);
        }

        // Two rows with different bank references are different transactions,
        // even when the amount repeats (e.g. several Rp50.000 pocket moves).
        if ($item->reference !== null && $item->reference !== '') {
            $query->where(fn ($q) => $q->whereNull('external_reference')->orWhere('external_reference', $item->reference));
        }

        if ($item->transaction_date !== null) {
            $from = $item->transaction_date->subDays(3)->toDateString();
            $to = $item->transaction_date->addDays(3)->toDateString();
            $query->whereBetween('transaction_date', [$from, $to]);
        }

        $candidates = $query->orderBy('id')->limit(10)->get();

        // Two distinct rows from the same source document/email with different balance_after
        // values are separate real transactions, not fuzzy duplicates.
        $itemBalance = $item->raw_item_json['balance_after'] ?? null;
        if ($itemBalance !== null && $itemBalance !== '') {
            $candidates = $candidates->filter(static function (Transaction $txn) use ($itemBalance): bool {
                $linkedBalances = TransactionSource::query()
                    ->where('transaction_id', $txn->id)
                    ->where('source_type', 'extraction_item')
                    ->pluck('source_id')
                    ->all();

                if ($linkedBalances === []) {
                    return true;
                }

                $existingBalances = ExtractionItem::query()
                    ->whereIn('id', $linkedBalances)
                    ->get(['raw_item_json'])
                    ->map(static fn (ExtractionItem $ei): mixed => $ei->raw_item_json['balance_after'] ?? null)
                    ->filter(static fn ($b): bool => $b !== null && $b !== '')
                    ->all();

                if ($existingBalances === []) {
                    return true;
                }

                return in_array((string) $itemBalance, array_map('strval', $existingBalances), true);
            })->values();
        }

        return $candidates;
    }

    private function sameSourceCandidateMatchesItem(
        Transaction $candidate,
        string $itemRef,
        ?string $itemDate,
        string $itemDesc,
        string $itemType,
        mixed $itemBalance,
    ): bool {
        $candRef = trim((string) ($candidate->external_reference ?? ''));
        if ($itemRef !== '' && $candRef !== '' && $itemRef !== $candRef) {
            return false;
        }
        if (($itemRef !== '') !== ($candRef !== '')) {
            return false;
        }

        if ($itemDate !== null && $candidate->transaction_date?->toDateString() !== $itemDate) {
            return false;
        }

        $candType = $candidate->transaction_type->value;
        if ($itemType !== '' && $candType !== $itemType) {
            return false;
        }

        if ($itemDesc !== '' && strtolower(trim((string) $candidate->description)) !== $itemDesc) {
            return false;
        }

        $hasRefMatch = $itemRef !== '' && $candRef !== '' && $itemRef === $candRef;
        $hasBalance = $itemBalance !== null && $itemBalance !== '';

        // Without a reference number or balance_after anchor, two same-day identical
        // purchases in one document cannot be proven duplicates — never drop silently.
        if (! $hasRefMatch && ! $hasBalance) {
            return false;
        }

        if ($hasBalance) {
            $linkedItemIds = TransactionSource::query()
                ->where('transaction_id', $candidate->id)
                ->where('source_type', 'extraction_item')
                ->pluck('source_id')
                ->all();

            if ($linkedItemIds === []) {
                return false;
            }

            $existingBalances = ExtractionItem::query()
                ->whereIn('id', $linkedItemIds)
                ->get(['raw_item_json'])
                ->map(static fn (ExtractionItem $ei): mixed => $ei->raw_item_json['balance_after'] ?? null)
                ->filter(static fn ($b): bool => $b !== null && $b !== '')
                ->all();

            if ($existingBalances === [] || ! in_array((string) $itemBalance, array_map('strval', $existingBalances), true)) {
                return false;
            }
        }

        return true;
    }

    public function attachEvidence(Transaction $transaction, ExtractionItem $item): void
    {
        $item->loadMissing('extractionResult');
        $result = $item->extractionResult;

        TransactionSource::query()->firstOrCreate(
            [
                'transaction_id' => $transaction->id,
                'source_type' => 'extraction_item',
                'source_id' => $item->id,
            ],
            [
                'source_reference' => $item->reference,
                'evidence_type' => 'ai_extraction',
                'linked_at' => now(),
            ],
        );

        if ($result?->document_id !== null) {
            TransactionSource::query()->firstOrCreate(
                [
                    'transaction_id' => $transaction->id,
                    'source_type' => 'document',
                    'source_id' => $result->document_id,
                ],
                [
                    'source_reference' => $item->reference,
                    'evidence_type' => 'supporting_document',
                    'linked_at' => now(),
                ],
            );
        }

        if ($result?->source_message_id !== null) {
            TransactionSource::query()->firstOrCreate(
                [
                    'transaction_id' => $transaction->id,
                    'source_type' => 'source_message',
                    'source_id' => $result->source_message_id,
                ],
                [
                    'source_reference' => $item->reference,
                    'evidence_type' => 'email_message',
                    'linked_at' => now(),
                ],
            );
        }
    }
}

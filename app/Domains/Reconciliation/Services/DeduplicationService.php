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

        // Priority 3: ExtractionItem or SourceMessage identity
        $itemSourceTxnIds = TransactionSource::query()
            ->where('source_type', 'extraction_item')
            ->where('source_id', $item->id)
            ->whereHas('transaction', fn ($q) => $q->where('user_id', $owner->id)->where('status', '!=', TransactionStatus::Excluded))
            ->pluck('transaction_id');
        $matchedIds = $matchedIds->merge($itemSourceTxnIds);

        if ($result?->source_message_id !== null) {
            $msgTxnIds = TransactionSource::query()
                ->where('source_type', 'source_message')
                ->where('source_id', $result->source_message_id)
                ->whereHas('transaction', fn ($q) => $q->where('user_id', $owner->id)->where('status', '!=', TransactionStatus::Excluded))
                ->pluck('transaction_id');
            $matchedIds = $matchedIds->merge($msgTxnIds);
        }

        // Priority 4: Document SHA-256 checksum identity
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
                $matchedIds = $matchedIds->merge($docTxnIds);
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

        return $query->orderBy('id')->limit(10)->get();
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

<?php

declare(strict_types=1);

namespace App\Http\Resources\Reconciliation;

use App\Domains\Reconciliation\Models\ReconciliationMatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ReconciliationMatch */
final class ReconciliationMatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'extraction_item_id' => $this->extraction_item_id,
            'source_transaction_id' => $this->source_transaction_id,
            'matched_transaction_id' => $this->matched_transaction_id,
            'match_type' => $this->match_type->value,
            'status' => $this->status->value,
            'confidence' => $this->confidence !== null ? (string) $this->confidence : null,
            'reason' => $this->reason,
            'candidate_transaction_ids' => $this->candidate_transaction_ids ?? [],
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'extraction_item' => $this->whenLoaded('extractionItem', fn () => $this->extractionItem !== null ? [
                'id' => $this->extractionItem->id,
                'transaction_type' => $this->extractionItem->transaction_type,
                'merchant' => $this->extractionItem->merchant,
                'transaction_date' => $this->extractionItem->transaction_date?->toDateString(),
                'amount' => $this->extractionItem->amount !== null ? (string) $this->extractionItem->amount : null,
                'currency' => $this->extractionItem->currency,
                'reference' => $this->extractionItem->reference,
            ] : null),
        ];
    }
}

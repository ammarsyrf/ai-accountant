<?php

declare(strict_types=1);

namespace App\Http\Resources\Reconciliation;

use App\Domains\Reconciliation\Models\ReconciliationMatch;
use App\Domains\Transactions\Models\Transaction;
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
            'extraction_item' => $this->whenLoaded('extractionItem', function (): ?array {
                $item = $this->extractionItem;
                if ($item === null) {
                    return null;
                }

                $result = $item->relationLoaded('extractionResult') ? $item->extractionResult : null;
                $sourceMessage = $result !== null && $result->relationLoaded('sourceMessage') ? $result->sourceMessage : null;
                $document = $result !== null && $result->relationLoaded('document') ? $result->document : null;

                return [
                    'id' => $item->id,
                    'transaction_type' => $item->transaction_type,
                    'merchant' => $item->merchant,
                    'description' => $item->description,
                    'transaction_date' => $item->transaction_date?->toDateString(),
                    'amount' => $item->amount !== null ? (string) $item->amount : null,
                    'currency' => $item->currency,
                    'payment_method' => $item->payment_method,
                    'payment_status' => $item->payment_status,
                    'suggested_category' => $item->suggested_category,
                    'reference' => $item->reference,
                    'line_items' => $result?->model === 'template:SteamReceiptParser:v1' && is_array($item->raw_item_json['line_items'] ?? null) ? $item->raw_item_json['line_items'] : [],
                    'source_subject' => $sourceMessage?->subject,
                    'source_sender' => $sourceMessage?->sender,
                    'source_snippet' => $sourceMessage?->snippet,
                    'source_received_at' => $sourceMessage?->received_at?->toIso8601String(),
                    'document_name' => $document?->original_filename,
                ];
            }),
            'matched_transaction' => $this->whenLoaded('matchedTransaction', fn (): ?array => $this->formatTransaction($this->matchedTransaction)),
            'source_transaction' => $this->whenLoaded('sourceTransaction', fn (): ?array => $this->formatTransaction($this->sourceTransaction)),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function formatTransaction(?Transaction $tx): ?array
    {
        if ($tx === null) {
            return null;
        }

        return [
            'id' => $tx->id,
            'transaction_type' => $tx->transaction_type->value,
            'transaction_date' => $tx->transaction_date?->toDateString(),
            'amount' => $tx->amount !== null ? (string) $tx->amount : null,
            'currency_code' => $tx->currency_code,
            'description' => $tx->description,
            'status' => $tx->status->value,
            'external_reference' => $tx->external_reference,
            'notes' => $tx->notes,
            'financial_account_id' => $tx->financial_account_id,
            'category_id' => $tx->category_id,
            'merchant_name' => $tx->relationLoaded('merchant') ? $tx->merchant?->name : null,
            'account_name' => $tx->relationLoaded('financialAccount') ? $tx->financialAccount?->name : null,
            'category_name' => $tx->relationLoaded('category') ? $tx->category?->name : null,
        ];
    }
}

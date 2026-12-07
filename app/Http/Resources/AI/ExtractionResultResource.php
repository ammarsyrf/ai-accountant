<?php

declare(strict_types=1);

namespace App\Http\Resources\AI;

use App\Domains\AI\Models\ExtractionItem;
use App\Domains\AI\Models\ExtractionResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ExtractionResult */
final class ExtractionResultResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document_id' => $this->document_id,
            'source_message_id' => $this->source_message_id,
            'provider' => $this->provider,
            'model' => $this->model,
            'prompt_version' => $this->prompt_version,
            'schema_version' => $this->schema_version,
            'confidence' => $this->confidence !== null ? (string) $this->confidence : null,
            'validation_status' => $this->validation_status->value,
            'validation_errors' => $this->validation_errors ?? [],
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'processed_at' => $this->processed_at?->toIso8601String(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (ExtractionItem $item): array => [
                'id' => $item->id,
                'transaction_type' => $item->transaction_type,
                'merchant' => $item->merchant,
                'transaction_date' => $item->transaction_date?->toDateString(),
                'amount' => $item->amount !== null ? (string) $item->amount : null,
                'currency' => $item->currency,
                'description' => $item->description,
                'payment_status' => $item->payment_status,
                'payment_method' => $item->payment_method,
                'reference' => $item->reference,
                'tax_amount' => $item->tax_amount !== null ? (string) $item->tax_amount : null,
                'fee_amount' => $item->fee_amount !== null ? (string) $item->fee_amount : null,
                'suggested_category' => $item->suggested_category,
                'confidence' => $item->confidence !== null ? (string) $item->confidence : null,
            ])->values()->all()),
        ];
    }
}

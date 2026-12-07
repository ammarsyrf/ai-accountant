<?php

declare(strict_types=1);

namespace App\Http\Resources\Transactions;

use App\Domains\Transactions\Models\TransactionSource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TransactionSource */
final class TransactionSourceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'source_reference' => $this->source_reference,
            'evidence_type' => $this->evidence_type,
            'linked_at' => $this->linked_at?->toIso8601String(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources\Ingestion;

use App\Domains\Ingestion\Models\IngestionEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin IngestionEvent */
final class IngestionEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'connected_account_id' => $this->connected_account_id,
            'source_message_id' => $this->source_message_id,
            'sync_run_id' => $this->sync_run_id,
            'idempotency_key' => $this->idempotency_key,
            'event_type' => $this->event_type,
            'status' => $this->status->value,
            'metadata' => $this->metadata ?? [],
            'processed_at' => $this->processed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

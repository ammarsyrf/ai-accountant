<?php

declare(strict_types=1);

namespace App\Http\Resources\Integrations;

use App\Domains\Integrations\Models\SyncRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SyncRun */
final class SyncRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'connected_account_id' => $this->connected_account_id,
            'status' => $this->status->value,
            'items_scanned' => $this->items_scanned,
            'items_processed' => $this->items_processed,
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'correlation_id' => $this->correlation_id,
            'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources\Ingestion;

use App\Domains\Ingestion\Models\SourceMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SourceMessage */
final class SourceMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'connected_account_id' => $this->connected_account_id,
            'account_email' => $this->whenLoaded('connectedAccount', fn () => $this->connectedAccount?->email_address),
            'provider' => $this->whenLoaded('connectedAccount', fn () => $this->connectedAccount?->provider->value),
            'external_message_id' => $this->external_message_id,
            'thread_id' => $this->thread_id,
            'sender' => $this->sender,
            'subject' => $this->subject,
            'received_at' => $this->received_at?->toIso8601String(),
            'snippet' => $this->snippet,
            'has_attachments' => $this->has_attachments,
            'attachment_count' => is_array($this->attachment_metadata) ? count($this->attachment_metadata) : 0,
            'attachment_metadata' => $this->attachment_metadata ?? [],
            'processing_status' => $this->processing_status->value,
        ];
    }
}

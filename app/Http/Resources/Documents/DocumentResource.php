<?php

declare(strict_types=1);

namespace App\Http\Resources\Documents;

use App\Domains\Documents\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Document */
final class DocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'source_message_id' => $this->source_message_id,
            'original_filename' => $this->original_filename,
            'mime_type' => $this->mime_type,
            'file_size' => $this->file_size,
            'checksum_sha256' => $this->checksum_sha256,
            'document_type' => $this->document_type->value,
            'status' => $this->status->value,
            'extracted_text' => $this->extracted_text,
            'extraction_metadata' => $this->extraction_metadata ?? [],
            'extraction_error' => $this->extraction_error,
            'extracted_at' => $this->extracted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

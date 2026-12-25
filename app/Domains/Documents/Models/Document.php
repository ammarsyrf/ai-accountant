<?php

declare(strict_types=1);

namespace App\Domains\Documents\Models;

use App\Domains\Documents\Enums\DocumentStatus;
use App\Domains\Documents\Enums\DocumentType;
use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Support\Security\Casts\SafeEncryptedString;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'source_message_id',
    'original_filename',
    'storage_disk',
    'storage_path',
    'mime_type',
    'file_size',
    'checksum_sha256',
    'document_type',
    'status',
    'extracted_text',
    'extraction_metadata',
    'extraction_error',
    'extracted_at',
    'retention_until',
])]
class Document extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'documents';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'document_type' => DocumentType::class,
            'status' => DocumentStatus::class,
            'extraction_metadata' => 'array',
            'extracted_text' => SafeEncryptedString::class,
            'extracted_at' => 'datetime',
            'retention_until' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SourceMessage, $this>
     */
    public function sourceMessage(): BelongsTo
    {
        return $this->belongsTo(SourceMessage::class, 'source_message_id');
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\AI\Models;

use App\Domains\AI\Enums\ExtractionValidationStatus;
use App\Domains\Documents\Models\Document;
use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Support\Security\Casts\SafeEncryptedArray;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'document_id',
    'source_message_id',
    'provider',
    'model',
    'prompt_version',
    'schema_version',
    'extracted_json',
    'confidence',
    'validation_status',
    'validation_errors',
    'error_code',
    'error_message',
    'processed_at',
])]
class ExtractionResult extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'extraction_results';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'extracted_json' => SafeEncryptedArray::class,
            'validation_errors' => 'array',
            'validation_status' => ExtractionValidationStatus::class,
            'processed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    /**
     * @return BelongsTo<SourceMessage, $this>
     */
    public function sourceMessage(): BelongsTo
    {
        return $this->belongsTo(SourceMessage::class, 'source_message_id');
    }

    /**
     * @return HasMany<ExtractionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ExtractionItem::class, 'extraction_result_id');
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Models;

use App\Domains\Ingestion\Enums\SourceMessageStatus;
use App\Domains\Integrations\Models\ConnectedAccount;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'connected_account_id',
    'external_message_id',
    'thread_id',
    'sender',
    'subject',
    'received_at',
    'snippet',
    'has_attachments',
    'attachment_metadata',
    'payload_hash',
    'processing_status',
])]
class SourceMessage extends Model
{
    protected $table = 'source_messages';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'has_attachments' => 'boolean',
            'attachment_metadata' => 'array',
            'processing_status' => SourceMessageStatus::class,
        ];
    }

    /**
     * @return BelongsTo<ConnectedAccount, $this>
     */
    public function connectedAccount(): BelongsTo
    {
        return $this->belongsTo(ConnectedAccount::class, 'connected_account_id');
    }

    /**
     * @return HasMany<IngestionEvent, $this>
     */
    public function ingestionEvents(): HasMany
    {
        return $this->hasMany(IngestionEvent::class, 'source_message_id');
    }
}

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
    'body_encrypted',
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
            'subject' => \App\Support\Security\Casts\SafeEncryptedString::class,
            'snippet' => \App\Support\Security\Casts\SafeEncryptedString::class,
            'has_attachments' => 'boolean',
            'attachment_metadata' => 'array',
            'body_encrypted' => 'encrypted',
            'processing_status' => SourceMessageStatus::class,
        ];
    }

    /**
     * Parsable text for template parsers: the decrypted body when we have one,
     * otherwise the Gmail snippet.
     */
    public function parsableText(): string
    {
        $body = $this->body_encrypted;
        // Some senders (PasporBCA) send a placeholder body like "-"; the snippet is richer.
        $text = is_string($body) && mb_strlen(trim($body)) >= 20 ? $body : (string) $this->snippet;

        $parts = array_filter([
            $this->sender !== null ? "From: {$this->sender}" : null,
            $this->subject !== null ? "Subject: {$this->subject}" : null,
            trim($text) !== '' ? $text : null,
        ], static fn (?string $part): bool => $part !== null);

        return implode("\n", $parts);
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

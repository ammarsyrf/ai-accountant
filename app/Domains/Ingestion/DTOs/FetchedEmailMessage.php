<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\DTOs;

use Carbon\CarbonImmutable;

final readonly class FetchedEmailMessage
{
    /**
     * @param  list<array{filename: string, mime_type: string, size: int, external_attachment_id: string}>  $attachments
     */
    public function __construct(
        public string $externalMessageId,
        public ?string $threadId,
        public ?string $sender,
        public ?string $subject,
        public ?CarbonImmutable $receivedAt,
        public ?string $snippet,
        public array $attachments = [],
        public ?string $body = null,
    ) {}

    /**
     * Text the parsers read: the e-mail body when available, else the Gmail snippet.
     */
    public function parsableText(): string
    {
        $parts = array_filter([
            $this->sender !== null ? "From: {$this->sender}" : null,
            $this->subject !== null ? "Subject: {$this->subject}" : null,
            $this->body !== null && trim($this->body) !== '' ? $this->body : $this->snippet,
        ], static fn (?string $part): bool => $part !== null && trim($part) !== '');

        return implode("\n", $parts);
    }

    public function payloadHash(): string
    {
        return hash('sha256', json_encode([
            'external_message_id' => $this->externalMessageId,
            'thread_id' => $this->threadId,
            'sender' => $this->sender,
            'subject' => $this->subject,
            'received_at' => $this->receivedAt?->toIso8601String(),
            'snippet' => $this->snippet,
            'attachments' => $this->attachments,
        ], JSON_THROW_ON_ERROR));
    }
}

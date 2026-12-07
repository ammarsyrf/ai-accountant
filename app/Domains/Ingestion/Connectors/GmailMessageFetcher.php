<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Connectors;

use App\Domains\Ingestion\Contracts\EmailMessageFetcherContract;
use App\Domains\Ingestion\DTOs\EmailFetchBatch;
use App\Domains\Ingestion\DTOs\FetchedEmailMessage;
use App\Domains\Integrations\Exceptions\IntegrationException;
use App\Domains\Integrations\Models\ConnectedAccount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

final class GmailMessageFetcher implements EmailMessageFetcherContract
{
    public function provider(): string
    {
        return 'gmail';
    }

    public function fetchMessages(
        ConnectedAccount $account,
        string $accessToken,
        ?string $cursor,
        int $limit = 50,
    ): EmailFetchBatch {
        $cursorState = $this->decodeCursor($cursor);

        $query = ['maxResults' => max(1, min(100, $limit))];
        if (isset($cursorState['page_token']) && is_string($cursorState['page_token']) && $cursorState['page_token'] !== '') {
            $query['pageToken'] = $cursorState['page_token'];
        } elseif (isset($cursorState['after_timestamp']) && is_int($cursorState['after_timestamp']) && $cursorState['after_timestamp'] > 0) {
            $query['q'] = 'after:'.$cursorState['after_timestamp'];
        }

        $listResponse = Http::withToken($accessToken)
            ->timeout(20)
            ->get('https://gmail.googleapis.com/gmail/v1/users/me/messages', $query);

        if (! $listResponse->successful()) {
            throw new IntegrationException('Failed to fetch Gmail message list.');
        }

        $listData = $listResponse->json();
        $messageRefs = is_array($listData['messages'] ?? null) ? $listData['messages'] : [];

        $messages = [];
        $maxTimestamp = is_int($cursorState['after_timestamp'] ?? null) ? $cursorState['after_timestamp'] : 0;

        foreach ($messageRefs as $ref) {
            $messageId = (string) ($ref['id'] ?? '');
            if ($messageId === '') {
                continue;
            }

            $detailResponse = Http::withToken($accessToken)
                ->timeout(20)
                ->get("https://gmail.googleapis.com/gmail/v1/users/me/messages/{$messageId}", [
                    'format' => 'metadata',
                    'metadataHeaders' => ['From', 'Subject', 'Date'],
                ]);

            if (! $detailResponse->successful()) {
                throw new IntegrationException("Failed to fetch Gmail message metadata for {$messageId}.");
            }

            $detail = $detailResponse->json();
            $fetched = $this->mapMessage($detail, $messageId);
            $messages[] = $fetched;

            if ($fetched->receivedAt !== null && $fetched->receivedAt->timestamp > $maxTimestamp) {
                $maxTimestamp = $fetched->receivedAt->timestamp;
            }
        }

        $nextPageToken = isset($listData['nextPageToken']) && is_string($listData['nextPageToken']) && $listData['nextPageToken'] !== ''
            ? $listData['nextPageToken']
            : null;

        if ($nextPageToken !== null) {
            return new EmailFetchBatch(
                messages: $messages,
                nextCursor: json_encode(['page_token' => $nextPageToken, 'after_timestamp' => $maxTimestamp], JSON_THROW_ON_ERROR),
                hasMore: true,
            );
        }

        $nextCursor = $maxTimestamp > 0
            ? json_encode(['after_timestamp' => $maxTimestamp], JSON_THROW_ON_ERROR)
            : $cursor;

        return new EmailFetchBatch(
            messages: $messages,
            nextCursor: $nextCursor,
            hasMore: false,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeCursor(?string $cursor): array
    {
        if ($cursor === null || $cursor === '') {
            return [];
        }

        $decoded = json_decode($cursor, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        return ['page_token' => $cursor];
    }

    /**
     * @param  array<string, mixed>  $detail
     */
    private function mapMessage(array $detail, string $fallbackId): FetchedEmailMessage
    {
        $headers = [];
        foreach (($detail['payload']['headers'] ?? []) as $header) {
            $name = strtolower((string) ($header['name'] ?? ''));
            if ($name !== '') {
                $headers[$name] = (string) ($header['value'] ?? '');
            }
        }

        $receivedAt = null;
        if (isset($detail['internalDate']) && is_numeric($detail['internalDate'])) {
            $receivedAt = CarbonImmutable::createFromTimestampUTC((int) floor(((int) $detail['internalDate']) / 1000));
        } elseif (isset($headers['date']) && $headers['date'] !== '') {
            try {
                $receivedAt = CarbonImmutable::parse($headers['date'])->utc();
            } catch (\Throwable) {
                $receivedAt = null;
            }
        }

        $attachments = $this->extractAttachments($detail['payload'] ?? []);
        $snippet = isset($detail['snippet']) && is_string($detail['snippet'])
            ? mb_substr(trim($detail['snippet']), 0, 500)
            : null;

        return new FetchedEmailMessage(
            externalMessageId: (string) ($detail['id'] ?? $fallbackId),
            threadId: isset($detail['threadId']) ? (string) $detail['threadId'] : null,
            sender: isset($headers['from']) && $headers['from'] !== '' ? mb_substr($headers['from'], 0, 255) : null,
            subject: isset($headers['subject']) && $headers['subject'] !== '' ? mb_substr($headers['subject'], 0, 500) : null,
            receivedAt: $receivedAt,
            snippet: $snippet,
            attachments: $attachments,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{filename: string, mime_type: string, size: int, external_attachment_id: string}>
     */
    private function extractAttachments(array $payload): array
    {
        $attachments = [];
        $parts = is_array($payload['parts'] ?? null) ? $payload['parts'] : [];

        foreach ($parts as $part) {
            if (! is_array($part)) {
                continue;
            }

            $filename = (string) ($part['filename'] ?? '');
            $attachmentId = (string) ($part['body']['attachmentId'] ?? '');
            if ($filename !== '' && $attachmentId !== '') {
                $attachments[] = [
                    'filename' => mb_substr($filename, 0, 255),
                    'mime_type' => (string) ($part['mimeType'] ?? 'application/octet-stream'),
                    'size' => (int) ($part['body']['size'] ?? 0),
                    'external_attachment_id' => $attachmentId,
                ];
            }

            if (is_array($part['parts'] ?? null)) {
                $attachments = [...$attachments, ...$this->extractAttachments($part)];
            }
        }

        return $attachments;
    }
}

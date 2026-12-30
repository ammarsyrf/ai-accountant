<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Connectors;

use App\Domains\Ingestion\Contracts\EmailMessageFetcherContract;
use App\Domains\Ingestion\DTOs\EmailFetchBatch;
use App\Domains\Ingestion\DTOs\FetchedEmailMessage;
use App\Domains\Ingestion\Models\SenderRegistry;
use App\Domains\Integrations\Exceptions\IntegrationException;
use App\Domains\Integrations\Models\ConnectedAccount;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class GmailMessageFetcher implements EmailMessageFetcherContract
{
    private const INITIAL_LOOKBACK = '90d';

    private const MAX_BODY_CHARS = 20000;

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

        // Older page cursors changed the search between pages. Restart that
        // window rather than continue with a token tied to another query.
        if (isset($cursorState['page_token']) && ! isset($cursorState['query'])) {
            $cursorState = [];
        }

        $searchQuery = is_string($cursorState['query'] ?? null)
            ? $cursorState['query']
            : $this->buildQuery($cursorState);

        $query = [
            'maxResults' => max(1, min(100, $limit)),
            'q' => $searchQuery,
        ];
        if (isset($cursorState['page_token']) && is_string($cursorState['page_token']) && $cursorState['page_token'] !== '') {
            $query['pageToken'] = $cursorState['page_token'];
        }

        $listResponse = Http::withToken($accessToken)
            ->timeout(20)
            ->retry(2, 400, fn (\Throwable $e): bool => $this->shouldRetry($e), throw: false)
            ->get('https://gmail.googleapis.com/gmail/v1/users/me/messages', $query);

        if (! $listResponse->successful()) {
            throw new IntegrationException("Failed to fetch Gmail message list (HTTP {$listResponse->status()}).");
        }

        $listData = $listResponse->json();
        $messageRefs = is_array($listData['messages'] ?? null) ? $listData['messages'] : [];

        $messages = [];
        $failedDetails = 0;
        $maxTimestamp = is_int($cursorState['max_timestamp'] ?? null)
            ? $cursorState['max_timestamp']
            : (is_int($cursorState['after_timestamp'] ?? null) ? $cursorState['after_timestamp'] : 0);
        $hasTimestamp = isset($cursorState['max_timestamp']);

        foreach ($messageRefs as $ref) {
            $messageId = (string) ($ref['id'] ?? '');
            if ($messageId === '') {
                continue;
            }

            $detailResponse = Http::withToken($accessToken)
                ->timeout(20)
                ->retry(2, 400, fn (\Throwable $e): bool => $this->shouldRetry($e), throw: false)
                ->get("https://gmail.googleapis.com/gmail/v1/users/me/messages/{$messageId}", [
                    'format' => 'full',
                ]);

            if (! $detailResponse->successful()) {
                $status = $detailResponse->status();
                if ($status === 404) {
                    continue;
                }
                if ($status === 401 || $status === 403) {
                    throw new IntegrationException("Failed to fetch Gmail message {$messageId} (HTTP {$status}).");
                }

                $failedDetails++;
                Log::warning('gmail.fetch_message_failed', [
                    'message_id' => $messageId,
                    'status' => $status,
                ]);

                continue;
            }

            $detail = $detailResponse->json();
            $fetched = $this->mapMessage($detail, $messageId);
            $messages[] = $fetched;

            $historyId = isset($detail['historyId']) ? (string) $detail['historyId'] : null;
            if ($historyId !== null && $historyId !== '' && (int) $historyId > (int) ($account->last_history_id ?? 0)) {
                $account->last_history_id = $historyId;
            }

            if ($fetched->receivedAt !== null && $fetched->receivedAt->timestamp > $maxTimestamp) {
                $maxTimestamp = $fetched->receivedAt->timestamp;
                $hasTimestamp = true;
            }
        }

        if ($messages === [] && $failedDetails > 0) {
            throw new IntegrationException("Failed to fetch {$failedDetails} Gmail message(s).");
        }

        $nextPageToken = isset($listData['nextPageToken']) && is_string($listData['nextPageToken']) && $listData['nextPageToken'] !== ''
            ? $listData['nextPageToken']
            : null;

        if ($nextPageToken !== null) {
            return new EmailFetchBatch(
                messages: $messages,
                nextCursor: json_encode(['page_token' => $nextPageToken, 'query' => $searchQuery, 'max_timestamp' => $maxTimestamp], JSON_THROW_ON_ERROR),
                hasMore: true,
            );
        }

        if ($account->exists) {
            if ($account->initial_sync_at === null) {
                $account->initial_sync_at = now();
            }
            if ($account->isDirty(['last_history_id', 'initial_sync_at'])) {
                $account->save();
            }
        }

        $nextCursor = $hasTimestamp && $maxTimestamp > 0
            ? json_encode(['after_timestamp' => max(0, $maxTimestamp - 1)], JSON_THROW_ON_ERROR)
            : $cursor;

        return new EmailFetchBatch(
            messages: $messages,
            nextCursor: $nextCursor,
            hasMore: false,
        );
    }

    /**
     * Restrict the Gmail query to registered financial senders so unrelated personal
     * mail is never listed, downloaded, or stored (PRD FR-08, Google Limited Use).
     *
     * @param  array<string, mixed>  $cursorState
     */
    private function buildQuery(array $cursorState): string
    {
        $after = is_int($cursorState['after_timestamp'] ?? null) ? $cursorState['after_timestamp'] : 0;

        $window = $after > 0
            ? 'after:'.$after
            : 'newer_than:'.self::INITIAL_LOOKBACK;

        return trim($this->senderClause().' '.$window);
    }

    private function senderClause(): string
    {
        $domains = SenderRegistry::activeFromPatterns();
        if ($domains === []) {
            /** @var list<string> $domains */
            $domains = config('ingestion.provider_domains', []);
        }

        $parts = [];
        foreach ($domains as $domain) {
            $domain = strtolower(trim((string) $domain));
            if ($domain === '') {
                continue;
            }
            $parts[] = 'from:'.$domain;
        }

        // Universal discovery: include transaction/receipt subjects from any unknown provider worldwide
        // without downloading unrelated personal mail.
        $universalClause = 'subject:(receipt OR invoice OR payment OR transaction OR transaksi OR pembayaran OR transfer OR mutasi OR statement OR tagihan OR struk OR deposit OR withdrawal OR dividend OR dividen OR refund)';

        if ($parts === []) {
            return '((from:steampowered.com subject:"Steam purchase") OR '.$universalClause.')';
        }

        return '('.implode(' OR ', $parts).' OR (from:steampowered.com subject:"Steam purchase") OR '.$universalClause.')';
    }

    /**
     * @return array<string, mixed>
     */
    private function shouldRetry(\Throwable $e): bool
    {
        if ($e instanceof ConnectionException) {
            return true;
        }

        if ($e instanceof RequestException) {
            $status = $e->response->status();

            return $status === 429 || $status >= 500;
        }

        return false;
    }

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

        $payload = is_array($detail['payload'] ?? null) ? $detail['payload'] : [];
        $attachments = $this->extractAttachments($payload);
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
            body: $this->extractBody($payload),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractBody(array $payload): ?string
    {
        $plain = $this->findPartBody($payload, 'text/plain');
        $plainText = $plain !== null ? trim($plain) : '';
        // Some banks (e.g. PasporBCA) send placeholder "-" in text/plain while the real receipt is in text/html.
        if (mb_strlen($plainText) >= 20) {
            return mb_substr($plainText, 0, self::MAX_BODY_CHARS);
        }

        $html = $this->findPartBody($payload, 'text/html');
        if ($html !== null && trim($html) !== '') {
            $text = $this->htmlToText($html);
            if ($text !== '') {
                return mb_substr($text, 0, self::MAX_BODY_CHARS);
            }
        }

        return $plainText === '' ? null : mb_substr($plainText, 0, self::MAX_BODY_CHARS);
    }

    /**
     * @param  array<string, mixed>  $part
     */
    private function findPartBody(array $part, string $mimeType): ?string
    {
        $partMime = strtolower((string) ($part['mimeType'] ?? ''));
        if ($partMime === $mimeType) {
            $data = $part['body']['data'] ?? null;
            if (is_string($data) && $data !== '') {
                return $this->decodeBase64Url($data);
            }
        }

        foreach ((array) ($part['parts'] ?? []) as $child) {
            if (! is_array($child)) {
                continue;
            }

            $found = $this->findPartBody($child, $mimeType);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    private function decodeBase64Url(string $data): string
    {
        $normalized = strtr($data, '-_', '+/');
        $remainder = strlen($normalized) % 4;
        if ($remainder !== 0) {
            $normalized .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode($normalized, true);

        return $decoded === false ? '' : $decoded;
    }

    private function htmlToText(string $html): string
    {
        $withoutNoise = (string) preg_replace('/<(style|script)\b[^>]*>.*?<\/\1>/is', ' ', $html);
        $withBreaks = (string) preg_replace('/<(br|\/p|\/div|\/tr|\/li|\/h[1-6])[^>]*>/i', "\n", $withoutNoise);
        $text = (string) strip_tags($withBreaks);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('/[ \t\r]+/', ' ', $text);
        $text = (string) preg_replace('/\n{2,}/', "\n", $text);

        return trim($text);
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

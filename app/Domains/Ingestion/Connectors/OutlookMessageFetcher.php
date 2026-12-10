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

final class OutlookMessageFetcher implements EmailMessageFetcherContract
{
    public function provider(): string
    {
        return 'outlook';
    }

    public function fetchMessages(
        ConnectedAccount $account,
        string $accessToken,
        ?string $cursor,
        int $limit = 50,
    ): EmailFetchBatch {
        $isDeltaOrNextLink = is_string($cursor) && str_starts_with($cursor, 'https://graph.microsoft.com/');

        $response = $isDeltaOrNextLink
            ? Http::withToken($accessToken)->timeout(20)->get($cursor)
            : Http::withToken($accessToken)->timeout(20)->get('https://graph.microsoft.com/v1.0/me/messages/delta', [
                '$top' => max(1, min(100, $limit)),
                '$select' => 'id,conversationId,from,subject,receivedDateTime,bodyPreview,body,hasAttachments',
            ]);

        if (! $response->successful()) {
            throw new IntegrationException('Failed to fetch Outlook messages.');
        }

        $data = $response->json();
        $items = is_array($data['value'] ?? null) ? $data['value'] : [];
        $messages = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $messageId = (string) ($item['id'] ?? '');
            if ($messageId === '') {
                continue;
            }

            $sender = $item['from']['emailAddress']['address'] ?? null;
            $receivedAt = null;
            if (isset($item['receivedDateTime']) && is_string($item['receivedDateTime'])) {
                try {
                    $receivedAt = CarbonImmutable::parse($item['receivedDateTime'])->utc();
                } catch (\Throwable) {
                    $receivedAt = null;
                }
            }

            $attachments = [];
            if (($item['hasAttachments'] ?? false) === true) {
                $attachments = $this->fetchAttachmentsMetadata($accessToken, $messageId);
            }

            $snippet = isset($item['bodyPreview']) && is_string($item['bodyPreview'])
                ? mb_substr(trim($item['bodyPreview']), 0, 500)
                : null;

            $body = $this->extractBody($item);

            $messages[] = new FetchedEmailMessage(
                externalMessageId: $messageId,
                threadId: isset($item['conversationId']) ? (string) $item['conversationId'] : null,
                sender: is_string($sender) ? mb_substr($sender, 0, 255) : null,
                subject: isset($item['subject']) && is_string($item['subject']) ? mb_substr($item['subject'], 0, 500) : null,
                receivedAt: $receivedAt,
                snippet: $snippet,
                attachments: $attachments,
                body: $body,
            );
        }

        $nextLink = isset($data['@odata.nextLink']) && is_string($data['@odata.nextLink'])
            ? $data['@odata.nextLink']
            : null;
        $deltaLink = isset($data['@odata.deltaLink']) && is_string($data['@odata.deltaLink'])
            ? $data['@odata.deltaLink']
            : null;

        return new EmailFetchBatch(
            messages: $messages,
            nextCursor: $nextLink ?? $deltaLink ?? $cursor,
            hasMore: $nextLink !== null,
        );
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function extractBody(array $item): ?string
    {
        $body = $item['body'] ?? null;
        if (! is_array($body)) {
            return null;
        }

        $content = $body['content'] ?? null;
        if (! is_string($content) || trim($content) === '') {
            return null;
        }

        $contentType = strtolower((string) ($body['contentType'] ?? 'text'));
        if ($contentType === 'html') {
            $content = html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $content = (string) preg_replace('/[ \t]+/', ' ', $content);
        $content = (string) preg_replace('/\n{2,}/', "\n", $content);

        return mb_substr(trim($content), 0, 20000);
    }

    /**
     * @return list<array{filename: string, mime_type: string, size: int, external_attachment_id: string}>
     */
    private function fetchAttachmentsMetadata(string $accessToken, string $messageId): array
    {
        $response = Http::withToken($accessToken)
            ->timeout(15)
            ->get("https://graph.microsoft.com/v1.0/me/messages/{$messageId}/attachments", [
                '$select' => 'id,name,contentType,size',
            ]);

        if (! $response->successful()) {
            return [];
        }

        $attachments = [];
        foreach (($response->json()['value'] ?? []) as $att) {
            if (! is_array($att)) {
                continue;
            }
            $name = (string) ($att['name'] ?? '');
            $id = (string) ($att['id'] ?? '');
            if ($name === '' || $id === '') {
                continue;
            }
            $attachments[] = [
                'filename' => mb_substr($name, 0, 255),
                'mime_type' => (string) ($att['contentType'] ?? 'application/octet-stream'),
                'size' => (int) ($att['size'] ?? 0),
                'external_attachment_id' => $id,
            ];
        }

        return $attachments;
    }
}

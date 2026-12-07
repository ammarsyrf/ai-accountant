<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Services;

use App\Domains\Ingestion\DTOs\FetchedEmailMessage;

final class EmailRelevanceFilter
{
    public function isRelevant(FetchedEmailMessage $message): bool
    {
        $sender = strtolower((string) ($message->sender ?? ''));
        $subject = strtolower((string) ($message->subject ?? ''));
        $snippet = strtolower((string) ($message->snippet ?? ''));

        /** @var list<string> $domains */
        $domains = config('ingestion.provider_domains', []);
        foreach ($domains as $domain) {
            if ($domain !== '' && str_contains($sender, strtolower($domain))) {
                return true;
            }
        }

        $searchable = trim("{$subject} {$snippet}");

        /** @var list<string> $keywords */
        $keywords = config('ingestion.keywords', []);
        foreach ($keywords as $keyword) {
            if ($keyword !== '' && str_contains($searchable, strtolower($keyword))) {
                return true;
            }
        }

        foreach ($message->attachments as $attachment) {
            $filename = strtolower($attachment['filename']);

            foreach ($keywords as $keyword) {
                if ($keyword !== '' && str_contains($filename, strtolower($keyword))) {
                    return true;
                }
            }

            $ext = pathinfo($filename, PATHINFO_EXTENSION);
            if (in_array($ext, ['pdf', 'csv', 'xlsx', 'xls'], true)) {
                return true;
            }
        }

        return false;
    }
}

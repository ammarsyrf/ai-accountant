<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Parsers;

use Carbon\CarbonImmutable;

/**
 * Sender-normalised view of an email, so parsers work against text/HTML rather
 * than the provider payload shape (PRD part C §1).
 */
final readonly class NormalizedEmail
{
    public function __construct(
        public string $from,
        public string $subject,
        public string $text,
        public CarbonImmutable $receivedAt,
    ) {}

    public static function fromMessage(
        ?string $from,
        ?string $subject,
        ?string $text,
        ?CarbonImmutable $receivedAt,
    ): self {
        $normalizedText = (string) preg_replace('/[ \t]+/', ' ', (string) $text);

        return new self(
            from: strtolower(trim((string) $from)),
            subject: trim((string) $subject),
            text: trim($normalizedText),
            receivedAt: $receivedAt ?? CarbonImmutable::now('UTC'),
        );
    }

    public function senderDomain(): string
    {
        $at = strrpos($this->from, '@');
        if ($at === false) {
            return '';
        }

        $domain = substr($this->from, $at + 1);
        $domain = trim($domain, " >\t\r\n");

        return strtolower($domain);
    }
}

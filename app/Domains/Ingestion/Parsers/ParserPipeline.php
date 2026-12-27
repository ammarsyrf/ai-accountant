<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Parsers;

use App\Domains\AI\DTOs\AiExtractionResponse;

/**
 * Selects the first template parser that recognises an email. Returns null when
 * no template matches, so the caller falls back to LLM/heuristic extraction
 * (PRD FR-11, FR-12).
 */
final class ParserPipeline
{
    /**
     * @param  iterable<EmailParser>  $parsers
     */
    public function __construct(
        private readonly iterable $parsers,
    ) {}

    /**
     * @return array{response: AiExtractionResponse, parser_class: class-string<EmailParser>, parser_version: int}|null
     */
    public function run(NormalizedEmail $email): ?array
    {
        foreach ($this->parsers as $parser) {
            if (! $parser->supports($email)) {
                continue;
            }

            $parsed = $parser->parse($email);
            if ($parsed === null) {
                if ($parser instanceof SteamReceiptParser) {
                    return null;
                }

                continue;
            }

            return [
                'response' => $parsed->toExtractionResponse($parser::class, 1),
                'parser_class' => $parser::class,
                'parser_version' => 1,
            ];
        }

        return null;
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Parsers;

interface EmailParser
{
    /** Registry slug this parser serves, e.g. "bca". */
    public function slug(): string;

    public function supports(NormalizedEmail $email): bool;

    public function parse(NormalizedEmail $email): ?ParsedTransaction;
}

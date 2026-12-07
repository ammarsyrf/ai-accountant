<?php

declare(strict_types=1);

namespace App\Domains\Documents\Contracts;

interface OcrEngineContract
{
    public function isAvailable(): bool;

    public function recognize(string $absolutePath): ?string;
}

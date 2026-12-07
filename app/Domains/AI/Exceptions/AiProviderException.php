<?php

declare(strict_types=1);

namespace App\Domains\AI\Exceptions;

use RuntimeException;

final class AiProviderException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'PROVIDER_ERROR',
    ) {
        parent::__construct($message);
    }
}

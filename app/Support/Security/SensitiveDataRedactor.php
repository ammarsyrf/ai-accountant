<?php

declare(strict_types=1);

namespace App\Support\Security;

final class SensitiveDataRedactor
{
    private const REDACT_KEY_PATTERN = '/(password|secret|token|api_key|apikey|authorization|cookie|otp|pin|cvv|private_key)/i';

    private const MASK_KEY_PATTERN = '/account_number/i';

    /**
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>
     */
    public static function redact(array $payload): array
    {
        $sanitized = [];

        foreach ($payload as $key => $value) {
            $keyString = (string) $key;

            if (preg_match(self::REDACT_KEY_PATTERN, $keyString) === 1) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            if (preg_match(self::MASK_KEY_PATTERN, $keyString) === 1 && is_string($value)) {
                $sanitized[$key] = self::maskAccountNumber($value);

                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = self::redact($value);

                continue;
            }

            $sanitized[$key] = $value;
        }

        return $sanitized;
    }

    public static function maskAccountNumber(string $value): string
    {
        $trimmed = trim($value);
        $length = strlen($trimmed);

        if ($length <= 4) {
            return '[MASKED]';
        }

        return str_repeat('*', $length - 4).substr($trimmed, -4);
    }
}

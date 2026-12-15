<?php

declare(strict_types=1);

namespace App\Support\Security\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Transition-safe encrypted JSON array cast: reads both ciphertext and legacy plaintext JSON,
 * and always writes ciphertext.
 *
 * @implements CastsAttributes<array<mixed>|null, array<mixed>|string|null>
 */
final class SafeEncryptedArray implements CastsAttributes
{
    /**
     * @return array<mixed>|null
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null) {
            return null;
        }

        if (is_array($value)) {
            return $value;
        }

        $raw = (string) $value;

        try {
            $json = Crypt::decryptString($raw);
        } catch (DecryptException) {
            $json = $raw;
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $json = is_string($value)
            ? $value
            : json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        return Crypt::encryptString($json);
    }
}

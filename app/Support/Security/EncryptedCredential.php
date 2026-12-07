<?php

declare(strict_types=1);

namespace App\Support\Security;

use Illuminate\Support\Facades\Crypt;
use JsonSerializable;
use Stringable;

final class EncryptedCredential implements JsonSerializable, Stringable
{
    private function __construct(
        private readonly string $ciphertext,
    ) {}

    public static function fromPlaintext(string $plaintext): self
    {
        return new self(Crypt::encryptString($plaintext));
    }

    public static function fromCiphertext(string $ciphertext): self
    {
        return new self($ciphertext);
    }

    public function ciphertext(): string
    {
        return $this->ciphertext;
    }

    public function reveal(): string
    {
        return Crypt::decryptString($this->ciphertext);
    }

    public function __toString(): string
    {
        return '[REDACTED]';
    }

    public function jsonSerialize(): string
    {
        return '[REDACTED]';
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['value' => '[REDACTED]'];
    }
}

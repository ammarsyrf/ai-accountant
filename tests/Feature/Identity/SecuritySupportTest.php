<?php

declare(strict_types=1);

use App\Support\Security\EncryptedCredential;
use App\Support\Security\SensitiveDataRedactor;

it('encrypts credentials at rest and never leaks plaintext or ciphertext when serialized', function (): void {
    $secret = 'ya29.super-secret-oauth-token';
    $credential = EncryptedCredential::fromPlaintext($secret);

    expect($credential->ciphertext())->not->toBe($secret)
        ->and($credential->ciphertext())->not->toContain($secret)
        ->and($credential->reveal())->toBe($secret)
        ->and(EncryptedCredential::fromCiphertext($credential->ciphertext())->reveal())->toBe($secret)
        ->and((string) $credential)->toBe('[REDACTED]')
        ->and(json_encode($credential))->toBe('"[REDACTED]"')
        ->and($credential->__debugInfo())->toBe(['value' => '[REDACTED]']);
});

it('recursively redacts sensitive keys and masks account numbers', function (): void {
    $payload = [
        'email' => 'owner@domain.com',
        'password' => 'Secret1234',
        'oauth' => [
            'access_token' => 'tok_abc',
            'refresh_token' => 'ref_xyz',
            'pin' => '123456',
            'otp' => '998877',
            'account_number' => '1234567890',
        ],
    ];

    $sanitized = SensitiveDataRedactor::redact($payload);

    expect($sanitized['email'])->toBe('owner@domain.com')
        ->and($sanitized['password'])->toBe('[REDACTED]')
        ->and($sanitized['oauth']['access_token'])->toBe('[REDACTED]')
        ->and($sanitized['oauth']['refresh_token'])->toBe('[REDACTED]')
        ->and($sanitized['oauth']['pin'])->toBe('[REDACTED]')
        ->and($sanitized['oauth']['otp'])->toBe('[REDACTED]')
        ->and($sanitized['oauth']['account_number'])->toBe('******7890');
});

<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Contracts;

use App\Domains\Integrations\DTOs\OAuthTokenPayload;

interface OAuthConnectorContract
{
    public function provider(): string;

    /**
     * @return list<string>
     */
    public function defaultScopes(): array;

    public function authorizationUrl(string $state, string $codeChallenge): string;

    public function exchangeCode(string $code, string $codeVerifier): OAuthTokenPayload;

    public function refreshToken(string $refreshToken): OAuthTokenPayload;

    public function revokeToken(string $token): void;
}

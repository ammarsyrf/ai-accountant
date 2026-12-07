<?php

declare(strict_types=1);

namespace App\Domains\Integrations\DTOs;

use Carbon\CarbonImmutable;

final readonly class OAuthTokenPayload
{
    /**
     * @param  list<string>  $scopes
     */
    public function __construct(
        public string $providerAccountId,
        public string $displayName,
        public ?string $emailAddress,
        public string $accessToken,
        public ?string $refreshToken,
        public ?CarbonImmutable $expiresAt,
        public array $scopes,
    ) {}
}

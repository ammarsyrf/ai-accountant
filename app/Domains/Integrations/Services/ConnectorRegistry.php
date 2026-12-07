<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Services;

use App\Domains\Integrations\Connectors\GmailOAuthConnector;
use App\Domains\Integrations\Connectors\OutlookOAuthConnector;
use App\Domains\Integrations\Contracts\OAuthConnectorContract;
use App\Domains\Integrations\Exceptions\IntegrationException;

final class ConnectorRegistry
{
    public function __construct(
        private readonly GmailOAuthConnector $gmail,
        private readonly OutlookOAuthConnector $outlook,
    ) {}

    public function forProvider(string $provider): OAuthConnectorContract
    {
        return match ($provider) {
            'gmail' => $this->gmail,
            'outlook' => $this->outlook,
            default => throw new IntegrationException("Unsupported OAuth provider: {$provider}."),
        };
    }
}

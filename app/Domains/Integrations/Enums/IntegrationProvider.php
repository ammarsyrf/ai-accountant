<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Enums;

enum IntegrationProvider: string
{
    case Gmail = 'gmail';
    case Outlook = 'outlook';
    case Bank = 'bank';
    case EWallet = 'ewallet';
    case Marketplace = 'marketplace';

    public static function isOAuthEmailProvider(string $provider): bool
    {
        return in_array($provider, [self::Gmail->value, self::Outlook->value], true);
    }
}

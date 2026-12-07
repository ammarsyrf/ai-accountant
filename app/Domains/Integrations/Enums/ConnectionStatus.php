<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Enums;

enum ConnectionStatus: string
{
    case Active = 'active';
    case ReauthRequired = 'reauth_required';
    case Disconnected = 'disconnected';
    case Error = 'error';
}

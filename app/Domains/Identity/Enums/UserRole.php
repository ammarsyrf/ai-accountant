<?php

declare(strict_types=1);

namespace App\Domains\Identity\Enums;

enum UserRole: string
{
    case Superadmin = 'superadmin';
    case Admin = 'admin';
    case User = 'user';
}

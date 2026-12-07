<?php

declare(strict_types=1);

namespace App\Domains\Identity\Contracts;

interface OwnedResource
{
    public function getOwnerId(): ?int;
}

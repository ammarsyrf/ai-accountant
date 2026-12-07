<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Policies;

use App\Domains\Identity\Policies\OwnedResourcePolicy;

final class IngestionEventPolicy extends OwnedResourcePolicy {}

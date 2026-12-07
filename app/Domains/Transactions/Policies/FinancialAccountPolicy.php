<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Policies;

use App\Domains\Identity\Policies\OwnedResourcePolicy;

final class FinancialAccountPolicy extends OwnedResourcePolicy {}

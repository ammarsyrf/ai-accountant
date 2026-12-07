<?php

declare(strict_types=1);

namespace App\Domains\Wealth\Enums;

enum ValuationMethod: string
{
    case Market = 'market';
    case Appraisal = 'appraisal';
    case Manual = 'manual';
    case Cost = 'cost';
}

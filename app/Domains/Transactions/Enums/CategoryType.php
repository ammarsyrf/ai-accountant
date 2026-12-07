<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Enums;

enum CategoryType: string
{
    case Income = 'income';
    case Expense = 'expense';
}

<?php

declare(strict_types=1);

namespace App\Domains\Documents\Enums;

enum DocumentType: string
{
    case Invoice = 'invoice';
    case Receipt = 'receipt';
    case BankStatement = 'bank_statement';
    case CsvExport = 'csv_export';
    case Other = 'other';
}

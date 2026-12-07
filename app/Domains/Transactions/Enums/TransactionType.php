<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Enums;

enum TransactionType: string
{
    case Income = 'income';
    case Expense = 'expense';
    case Transfer = 'transfer';
    case Refund = 'refund';
    case Fee = 'fee';
    case Adjustment = 'adjustment';
    case AssetPurchase = 'asset_purchase';
    case LiabilityPayment = 'liability_payment';
    case Investment = 'investment';
}

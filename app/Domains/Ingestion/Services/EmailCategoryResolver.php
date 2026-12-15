<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Services;

use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Category;
use App\Models\User;

final class EmailCategoryResolver
{
    public function resolve(User $owner, TransactionType $type, ?string $merchant): ?int
    {
        if ($type !== TransactionType::Expense || $merchant === null) {
            return null;
        }

        // Match only identifiable merchants or services, not arbitrary email
        // body text, which may contain promotions or unrelated transactions.
        $name = match (true) {
            (bool) preg_match('/\b(gofood|grabfood|indomaret|alfamart)\b/i', $merchant) => 'Food & Groceries',
            (bool) preg_match('/\b(goride|gocar|grabcar|grabbike|spbu)\b/i', $merchant) => 'Transport',
            (bool) preg_match('/\b(netflix|spotify)\b/i', $merchant) => 'Subscriptions & Digital',
            default => null,
        };

        return $name === null ? null : Category::query()->forOwner($owner)
            ->where('name', $name)->where('category_type', 'expense')->value('id');
    }
}

<?php

declare(strict_types=1);

use App\Domains\Ingestion\Services\EmailCategoryResolver;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Category;
use App\Models\User;

it('assigns only clearly recognized merchants to an owned expense category', function (): void {
    $owner = User::factory()->create();
    app(\App\Domains\Transactions\Services\TransactionBootstrapper::class)->bootstrapOwner($owner);
    $resolver = app(EmailCategoryResolver::class);
    $food = Category::query()->forOwner($owner)->where('name', 'Food & Groceries')->firstOrFail();
    expect($resolver->resolve($owner, TransactionType::Expense, 'INDOMARET'))->toBe($food->id)
        ->and($resolver->resolve($owner, TransactionType::Expense, 'SHOPEE'))->toBeNull()
        ->and($resolver->resolve($owner, TransactionType::Income, 'INDOMARET'))->toBeNull();
});

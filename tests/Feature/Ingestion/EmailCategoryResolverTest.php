<?php

declare(strict_types=1);

use App\Domains\Ingestion\Services\EmailCategoryResolver;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Category;
use App\Models\User;

it('maps merchants to owner categories and never leaves an email expense uncategorised', function (): void {
    $owner = User::factory()->create();
    app(\App\Domains\Transactions\Services\TransactionBootstrapper::class)->bootstrapOwner($owner);
    $resolver = app(EmailCategoryResolver::class);
    $id = fn (string $name) => Category::query()->forOwner($owner)->where('name', $name)->value('id');

    expect($resolver->resolve($owner, TransactionType::Expense, 'INDOMARET'))->toBe($id('Food & Groceries'))
        ->and($resolver->resolve($owner, TransactionType::Expense, 'Spbu 34.164.08'))->toBe($id('Transport'))
        ->and($resolver->resolve($owner, TransactionType::Expense, 'Random Toko'))->toBe($id('General Expenses'))
        ->and($resolver->resolve($owner, TransactionType::Income, 'INDOMARET'))->toBe($id('Other Income'))
        ->and($resolver->resolve($owner, TransactionType::Transfer, 'Poket'))->toBeNull();
});

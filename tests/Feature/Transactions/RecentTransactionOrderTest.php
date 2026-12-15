<?php

declare(strict_types=1);

use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;

it('shows newly added transactions first even if their transaction date is older', function (): void {
    $user = User::factory()->create();
    $service = app(TransactionService::class);
    $newerDate = $service->createManual($user, ['transaction_type' => TransactionType::Expense, 'transaction_date' => '2026-12-10', 'description' => 'Earlier import', 'amount' => '10000']);
    $olderDate = $service->createManual($user, ['transaction_type' => TransactionType::Expense, 'transaction_date' => '2026-11-01', 'description' => 'Later import', 'amount' => '20000']);

    $this->actingAs($user)->get('/transactions')->assertInertia(fn ($page) => $page
        ->where('transactions.0.id', $olderDate->id)->where('transactions.1.id', $newerDate->id));
    $this->actingAs($user)->get('/')->assertInertia(fn ($page) => $page
        ->where('recentTransactions.0.id', $olderDate->id)->where('recentTransactions.1.id', $newerDate->id));
});

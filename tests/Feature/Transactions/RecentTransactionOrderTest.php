<?php

declare(strict_types=1);

use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;

it('orders transactions by transaction_date desc with id desc tie-breaker', function (): void {
    $user = User::factory()->create();
    $service = app(TransactionService::class);
    $newerDateFirst = $service->createManual($user, ['transaction_type' => TransactionType::Expense, 'transaction_date' => '2026-12-10', 'description' => 'Earlier import', 'amount' => '10000']);
    $newerDateSecond = $service->createManual($user, ['transaction_type' => TransactionType::Expense, 'transaction_date' => '2026-12-10', 'description' => 'Same date later import', 'amount' => '15000']);
    $olderDate = $service->createManual($user, ['transaction_type' => TransactionType::Expense, 'transaction_date' => '2026-11-01', 'description' => 'Historical import', 'amount' => '20000']);

    $this->actingAs($user)->get('/transactions')->assertInertia(fn ($page) => $page
        ->where('transactions.0.id', $newerDateSecond->id)
        ->where('transactions.1.id', $newerDateFirst->id)
        ->where('transactions.2.id', $olderDate->id));

    $this->actingAs($user)->get('/?period=all')->assertInertia(fn ($page) => $page
        ->where('recentTransactions.0.id', $newerDateSecond->id)
        ->where('recentTransactions.1.id', $newerDateFirst->id)
        ->where('recentTransactions.2.id', $olderDate->id));
});

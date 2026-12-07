<?php

declare(strict_types=1);

use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Domains\Transactions\Services\TransactionBootstrapper;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;

it('blocks cross-owner access and cross-owner account references on transactions', function (): void {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    app(TransactionBootstrapper::class)->bootstrapOwner($userA);
    app(TransactionBootstrapper::class)->bootstrapOwner($userB);

    $bankA = app(FinancialAccountService::class)->create($userA, [
        'name' => 'Bank A',
        'account_type' => FinancialAccountType::Bank,
    ]);

    $bankB = app(FinancialAccountService::class)->create($userB, [
        'name' => 'Bank B',
        'account_type' => FinancialAccountType::Bank,
    ]);

    $txnB = app(TransactionService::class)->createManual($userB, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-07',
        'description' => 'Owner B expense',
        'amount' => '50000.00',
        'financial_account_id' => $bankB->id,
    ]);

    // User A cannot view, update, post, or reverse User B's transaction
    $this->actingAs($userA)->getJson("/api/v1/transactions/{$txnB->id}")->assertForbidden();
    $this->actingAs($userA)->patchJson("/api/v1/transactions/{$txnB->id}", ['description' => 'Hack'])->assertForbidden();
    $this->actingAs($userA)->postJson("/api/v1/transactions/{$txnB->id}/post")->assertForbidden();
    $this->actingAs($userA)->postJson("/api/v1/transactions/{$txnB->id}/reverse", ['reason' => 'Hack'])->assertForbidden();

    // User A cannot create a transaction referencing User B's financial account
    $this->actingAs($userA)->postJson('/api/v1/transactions', [
        'transaction_type' => 'expense',
        'transaction_date' => '2026-12-07',
        'description' => 'Cross-owner account injection',
        'amount' => '50000.00',
        'financial_account_id' => $bankB->id,
    ])->assertStatus(422);

    expect($bankA->isOwnedBy($userA))->toBeTrue();
});

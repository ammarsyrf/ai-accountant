<?php

declare(strict_types=1);

use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Models\User;

it('updates owner financial account name, institution, and masked number and blocks cross-owner access', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $account = app(FinancialAccountService::class)->create($owner, [
        'name' => 'BCA',
        'institution' => 'Bank Central Asia',
        'account_type' => FinancialAccountType::Bank,
    ]);

    $this->actingAs($owner)
        ->put("/transactions/accounts/{$account->id}", [
            'name' => 'BCA Utama',
            'institution' => 'PT Bank Central Asia Tbk',
            'account_number' => '6872183309',
        ])
        ->assertRedirect();

    $account->refresh();
    expect($account->name)->toBe('BCA Utama')
        ->and($account->institution)->toBe('PT Bank Central Asia Tbk')
        ->and($account->account_number_masked)->toBe('******3309');

    $this->actingAs($other)
        ->put("/transactions/accounts/{$account->id}", [
            'name' => 'Hacked',
        ])
        ->assertForbidden();
});

it('deletes unused accounts, archives accounts with history, and blocks cross-owner delete', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $service = app(FinancialAccountService::class);

    $unused = $service->create($owner, [
        'name' => 'Kantong Kosong',
        'account_type' => FinancialAccountType::Savings,
    ]);

    $used = $service->create($owner, [
        'name' => 'BCA Aktif',
        'account_type' => FinancialAccountType::Bank,
    ]);

    Transaction::query()->create([
        'user_id' => $owner->id,
        'financial_account_id' => $used->id,
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-25',
        'description' => 'Kopi',
        'amount' => '15000.00',
        'currency_code' => 'IDR',
        'status' => TransactionStatus::Confirmed,
    ]);

    // Cross-owner delete is blocked.
    $this->actingAs($other)
        ->delete("/transactions/accounts/{$unused->id}")
        ->assertForbidden();
    expect($unused->fresh())->not->toBeNull();

    // Unused zero-balance account is hard-deleted.
    $this->actingAs($owner)
        ->delete("/transactions/accounts/{$unused->id}")
        ->assertRedirect();
    expect($unused->fresh())->toBeNull();

    // Account with transactions is archived (is_active = false) and history stays intact.
    $this->actingAs($owner)
        ->delete("/transactions/accounts/{$used->id}")
        ->assertRedirect();
    expect($used->fresh()?->is_active)->toBeFalse()
        ->and(Transaction::query()->where('financial_account_id', $used->id)->exists())->toBeTrue();

    // Archived account is hidden from active /transactions list (default Kas Tunai may be bootstrapped).
    $this->actingAs($owner)
        ->get('/transactions')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('financialAccounts', fn ($accounts): bool => ! collect($accounts)->pluck('id')->contains($used->id)));
});

it('updates unposted transactions, blocks cross-owner access, and protects posted transactions', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $account = app(FinancialAccountService::class)->create($owner, [
        'name' => 'BCA',
        'institution' => 'Bank Central Asia',
        'account_type' => FinancialAccountType::Bank,
    ]);

    $tx = Transaction::query()->create([
        'user_id' => $owner->id,
        'financial_account_id' => $account->id,
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-25',
        'description' => 'Old desc',
        'amount' => '15000.00',
        'currency_code' => 'IDR',
        'status' => TransactionStatus::Confirmed,
    ]);

    $this->actingAs($owner)
        ->put("/transactions/{$tx->id}", [
            'description' => 'SHOPEEFOOD 3DS',
            'amount' => '37420.00',
            'transaction_date' => '2026-12-25',
            'financial_account_id' => $account->id,
            'notes' => 'Makan siang',
        ])
        ->assertRedirect();

    $tx->refresh();
    expect($tx->description)->toBe('SHOPEEFOOD 3DS')
        ->and($tx->amount)->toBe('37420.00')
        ->and($tx->notes)->toBe('Makan siang');

    $this->actingAs($other)
        ->put("/transactions/{$tx->id}", ['description' => 'Nope'])
        ->assertForbidden();

    $tx->forceFill(['status' => TransactionStatus::Posted])->save();

    $this->actingAs($owner)
        ->put("/transactions/{$tx->id}", ['description' => 'Should fail'])
        ->assertForbidden();

    expect($tx->fresh()->description)->toBe('SHOPEEFOOD 3DS');
});

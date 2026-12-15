<?php

declare(strict_types=1);

use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('Phase 2: manual and email-sourced confirmed transactions are counted in dashboard without ledger posting and can be edited or deleted directly', function (): void {
    $user = User::factory()->create();
    $service = app(TransactionService::class);

    // Create a confirmed transaction without posting to ledger
    $tx = Transaction::query()->create([
        'user_id' => $user->id,
        'transaction_type' => 'expense',
        'status' => TransactionStatus::Confirmed,
        'source_type' => 'manual',
        'transaction_date' => '2026-12-15',
        'amount' => '75000.00',
        'currency' => 'IDR',
        'description' => 'Coffee Shop',
    ]);

    expect(JournalEntry::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(Transaction::query()->where('user_id', $user->id)->counted()->sum('amount'))->toEqual('75000.00');

    // Edit confirmed transaction directly without ledger reversal
    $updated = $service->updateUnposted($user, $tx, [
        'amount' => '80000.00',
        'description' => 'Coffee Shop Updated',
    ]);

    expect($updated->amount)->toBe('80000.00')
        ->and($updated->description)->toBe('Coffee Shop Updated')
        ->and(Transaction::query()->where('user_id', $user->id)->counted()->sum('amount'))->toEqual('80000.00');

    // Delete confirmed transaction directly without ledger reversal
    $service->delete($user, $updated);

    expect(Transaction::query()->whereKey($tx->id)->exists())->toBeFalse()
        ->and(Transaction::query()->where('user_id', $user->id)->counted()->count())->toBe(0);
});

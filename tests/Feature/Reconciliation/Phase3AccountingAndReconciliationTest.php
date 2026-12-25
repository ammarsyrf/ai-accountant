<?php

declare(strict_types=1);

use App\Domains\AI\Enums\ExtractionValidationStatus;
use App\Domains\AI\Models\ExtractionItem;
use App\Domains\AI\Models\ExtractionResult;
use App\Domains\Reconciliation\Services\AnomalyDetectionService;
use App\Domains\Reconciliation\Services\InternalTransferMatcher;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;

it('matches outgoing/incoming internal transfers across distinct owned accounts without matching external transfers', function (): void {
    $owner = User::factory()->create();
    $accounts = app(FinancialAccountService::class);
    $txns = app(TransactionService::class);
    $matcher = app(InternalTransferMatcher::class);

    $bca = $accounts->create($owner, ['name' => 'BCA', 'account_type' => FinancialAccountType::Bank]);
    $gopay = $accounts->create($owner, ['name' => 'GoPay', 'account_type' => FinancialAccountType::EWallet]);

    $out = $txns->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-20',
        'description' => 'Top Up GoPay',
        'amount' => '200000.00',
        'financial_account_id' => $bca->id,
    ]);
    $in = $txns->createManual($owner, [
        'transaction_type' => TransactionType::Income,
        'transaction_date' => '2026-12-20',
        'description' => 'Saldo masuk dari BCA',
        'amount' => '200000.00',
        'financial_account_id' => $gopay->id,
    ]);
    // External transfer to someone else (no matching incoming in owned accounts).
    $txns->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-21',
        'description' => 'Transfer ke Budi',
        'amount' => '75000.00',
        'financial_account_id' => $bca->id,
    ]);

    $candidates = $matcher->findCandidates($owner);
    expect($candidates)->toHaveCount(1)
        ->and($candidates[0]['outgoing_id'])->toBe($out->id)
        ->and($candidates[0]['incoming_id'])->toBe($in->id);

    expect($matcher->linkUnpostedPair($owner, $out, $in))->toBeTrue();
    expect($out->fresh()->transaction_type)->toBe(TransactionType::Transfer)
        ->and($in->fresh()->transaction_type)->toBe(TransactionType::Transfer)
        ->and($out->fresh()->linked_transaction_id)->toBe($in->id);

    // Posted transactions cannot be mutated by the transfer matcher.
    $postedOut = $txns->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-22',
        'description' => 'Posted transfer',
        'amount' => '50000.00',
        'financial_account_id' => $bca->id,
        'auto_post' => true,
        'status' => TransactionStatus::Confirmed,
    ]);
    expect($matcher->linkUnpostedPair($owner, $postedOut, $in))->toBeFalse();
});

it('detects statement balance mismatches, duplicate charges, unusual amounts, and balance discontinuities', function (): void {
    $owner = User::factory()->create();
    $accounts = app(FinancialAccountService::class);
    $txns = app(TransactionService::class);
    $detector = app(AnomalyDetectionService::class);

    $check = $detector->checkStatementBalance('1000000.00', '250000.00', '300000.00', '940000.00');
    expect($check['matched'])->toBeFalse()
        ->and($check['expected'])->toBe('950000.00')
        ->and($check['difference'])->toBe('-10000.00');

    $bca = $accounts->create($owner, ['name' => 'BCA', 'account_type' => FinancialAccountType::Bank]);
    for ($i = 1; $i <= 5; $i++) {
        $txns->createManual($owner, [
            'transaction_type' => TransactionType::Expense,
            'transaction_date' => '2026-12-10',
            'description' => $i <= 2 ? 'Double Charge' : "Coffee {$i}",
            'amount' => '20000.00',
            'financial_account_id' => $bca->id,
        ]);
    }
    $txns->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-11',
        'description' => 'Huge Purchase',
        'amount' => '500000.00',
        'financial_account_id' => $bca->id,
    ]);

    $anomalies = $detector->detectForOwner($owner);
    $types = array_column($anomalies, 'type');
    expect($types)->toContain('duplicate_charge')
        ->and($types)->toContain('unusual_amount');

    $er = ExtractionResult::query()->create([
        'user_id' => $owner->id,
        'provider' => 'gemini',
        'model' => 'test',
        'validation_status' => ExtractionValidationStatus::Valid,
        'processed_at' => now(),
    ]);
    $item1 = ExtractionItem::query()->create([
        'extraction_result_id' => $er->id,
        'user_id' => $owner->id,
        'transaction_type' => 'expense',
        'amount' => '50000.00',
        'currency' => 'IDR',
        'raw_item_json' => ['balance_after' => '1000000.00'],
    ]);
    $item2 = ExtractionItem::query()->create([
        'extraction_result_id' => $er->id,
        'user_id' => $owner->id,
        'transaction_type' => 'expense',
        'amount' => '100000.00',
        'currency' => 'IDR',
        'raw_item_json' => ['balance_after' => '850000.00'], // missing Rp 50.000 transaction!
    ]);

    $gaps = $detector->detectBalanceDiscontinuities([$item1, $item2]);
    expect($gaps)->toHaveCount(1)
        ->and($gaps[0]['expected_balance'])->toBe('900000.00')
        ->and($gaps[0]['actual_balance'])->toBe('850000.00')
        ->and($gaps[0]['difference'])->toBe('-50000.00');
});

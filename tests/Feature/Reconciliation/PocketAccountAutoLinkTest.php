<?php

declare(strict_types=1);

use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\AI\Enums\ExtractionValidationStatus;
use App\Domains\AI\Models\ExtractionItem;
use App\Domains\AI\Models\ExtractionResult;
use App\Domains\Reconciliation\Services\ReconciliationService;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;

it('auto-creates Savings pocket accounts and links transfer direction for move-in and withdraw', function (): void {
    $owner = User::factory()->create();
    app(AccountingBootstrapper::class)->bootstrapOwner($owner);
    $bankCoaId = ChartOfAccount::query()->forOwner($owner)->where('code', '1120')->value('id');

    $bca = FinancialAccount::query()->create([
        'user_id' => $owner->id,
        'chart_of_account_id' => $bankCoaId,
        'name' => 'BCA',
        'institution' => 'Bank Central Asia',
        'account_type' => FinancialAccountType::Bank,
        'currency_code' => 'IDR',
        'opening_balance' => '500000.00',
        'is_active' => true,
    ]);

    $result = ExtractionResult::query()->create([
        'user_id' => $owner->id,
        'provider' => 'template',
        'model' => 'bca_journal',
        'prompt_version' => 'v2',
        'schema_version' => '2.0',
        'validation_status' => ExtractionValidationStatus::Valid,
        'processed_at' => now(),
    ]);

    $itemIn = ExtractionItem::query()->create([
        'user_id' => $owner->id,
        'extraction_result_id' => $result->id,
        'transaction_type' => 'transfer',
        'transaction_date' => '2026-12-25',
        'description' => 'Pindah ke Poket Jajan',
        'amount' => '13785.00',
        'currency_code' => 'IDR',
        'reference' => 'PKT-IN-001',
    ]);

    $itemOut = ExtractionItem::query()->create([
        'user_id' => $owner->id,
        'extraction_result_id' => $result->id,
        'transaction_type' => 'transfer',
        'transaction_date' => '2026-12-26',
        'description' => 'Tarik dari Poket Jajan',
        'amount' => '13785.00',
        'currency_code' => 'IDR',
        'reference' => 'PKT-OUT-001',
    ]);

    $recon = app(ReconciliationService::class);
    $recon->evaluateExtractionItem($owner, $itemIn, $bca->id);
    $recon->evaluateExtractionItem($owner, $itemOut, $bca->id);

    $pocket = FinancialAccount::query()->forOwner($owner)->where('name', 'BCA - Poket Jajan')->first();
    expect($pocket)->not->toBeNull();
    expect($pocket->account_type)->toBe(FinancialAccountType::Savings);
    expect($pocket->chartOfAccount->code)->toBe('1200');

    // Only one pocket account should be created even across move-in and withdraw
    expect(FinancialAccount::query()->forOwner($owner)->where('name', 'BCA - Poket Jajan')->count())->toBe(1);

    $txnIn = Transaction::query()->forOwner($owner)->where('external_reference', 'PKT-IN-001')->first();
    expect($txnIn->transaction_type)->toBe(TransactionType::Transfer);
    expect($txnIn->financial_account_id)->toBe($bca->id);
    expect($txnIn->destination_financial_account_id)->toBe($pocket->id);

    $txnOut = Transaction::query()->forOwner($owner)->where('external_reference', 'PKT-OUT-001')->first();
    expect($txnOut->transaction_type)->toBe(TransactionType::Transfer);
    expect($txnOut->financial_account_id)->toBe($pocket->id);
    expect($txnOut->destination_financial_account_id)->toBe($bca->id);
});

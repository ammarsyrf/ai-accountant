<?php

declare(strict_types=1);

use App\Domains\AI\Enums\ExtractionValidationStatus;
use App\Domains\AI\Models\ExtractionItem;
use App\Domains\AI\Models\ExtractionResult;
use App\Domains\Documents\Enums\DocumentStatus;
use App\Domains\Documents\Enums\DocumentType;
use App\Domains\Documents\Models\Document;
use App\Domains\Ingestion\Enums\SourceMessageStatus;
use App\Domains\Ingestion\Models\SenderRegistry;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Ingestion\Services\EmailAccountResolver;
use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Reconciliation\Enums\ReconciliationMatchStatus;
use App\Domains\Reconciliation\Enums\ReconciliationMatchType;
use App\Domains\Reconciliation\Services\ReconciliationService;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Models\TransactionSource;
use App\Models\User;
use Database\Seeders\SenderRegistrySeeder;

it('preserves all 30 distinct transactions extracted from a single PDF statement', function (): void {
    $owner = User::factory()->create();
    $reconciliation = app(ReconciliationService::class);

    $doc = Document::query()->create([
        'user_id' => $owner->id,
        'original_filename' => 'bca-30-rows.pdf',
        'storage_disk' => 'documents',
        'storage_path' => 'owner-1/bca-30-rows.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 4096,
        'checksum_sha256' => hash('sha256', 'bca-30-rows-pdf'),
        'document_type' => DocumentType::BankStatement,
        'status' => DocumentStatus::Extracted,
    ]);

    $result = ExtractionResult::query()->create([
        'user_id' => $owner->id,
        'document_id' => $doc->id,
        'provider' => 'gemini',
        'model' => 'gemini-2.5-flash',
        'validation_status' => ExtractionValidationStatus::Valid,
        'processed_at' => now(),
    ]);

    for ($i = 1; $i <= 30; $i++) {
        $item = ExtractionItem::query()->create([
            'extraction_result_id' => $result->id,
            'user_id' => $owner->id,
            'transaction_type' => 'expense',
            'merchant' => "Merchant {$i}",
            'transaction_date' => sprintf('2026-12-%02d', (($i - 1) % 28) + 1),
            'amount' => sprintf('%d.00', 10000 + ($i * 1000)),
            'currency' => 'IDR',
            'description' => "Statement Row {$i}",
            'reference' => sprintf('STMT-REF-%03d', $i),
            'raw_item_json' => ['balance_after' => sprintf('%d.00', 5000000 - ($i * 1000))],
            'confidence' => '0.9500',
        ]);

        $match = $reconciliation->evaluateExtractionItem($owner, $item);
        expect($match->match_type)->toBe(ReconciliationMatchType::NewCandidate)
            ->and($match->status)->toBe(ReconciliationMatchStatus::Resolved);
    }

    expect(Transaction::query()->where('user_id', $owner->id)->count())->toBe(30);
});

it('preserves 5 distinct transactions from a single email source message', function (): void {
    $owner = User::factory()->create();
    $reconciliation = app(ReconciliationService::class);

    $conn = ConnectedAccount::query()->create([
        'user_id' => $owner->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Owner Gmail',
        'email_address' => 'owner@example.test',
        'status' => ConnectionStatus::Active,
    ]);

    $msg = SourceMessage::query()->create([
        'connected_account_id' => $conn->id,
        'external_message_id' => 'multi-tx-email-1',
        'sender' => 'BCA <bca@bca.co.id>',
        'subject' => 'Daily Digest',
        'payload_hash' => hash('sha256', 'multi-tx-email-1'),
        'processing_status' => SourceMessageStatus::Queued,
    ]);

    $result = ExtractionResult::query()->create([
        'user_id' => $owner->id,
        'source_message_id' => $msg->id,
        'provider' => 'gemini',
        'model' => 'gemini-2.5-flash',
        'validation_status' => ExtractionValidationStatus::Valid,
        'processed_at' => now(),
    ]);

    for ($i = 1; $i <= 5; $i++) {
        $item = ExtractionItem::query()->create([
            'extraction_result_id' => $result->id,
            'user_id' => $owner->id,
            'transaction_type' => 'expense',
            'transaction_date' => '2026-12-20',
            'amount' => '25000.00',
            'currency' => 'IDR',
            'description' => 'Kopi Kenangan',
            'reference' => "EML-REF-{$i}",
            'raw_item_json' => ['balance_after' => (string) (500000 - ($i * 25000)).'.00'],
            'confidence' => '0.9500',
        ]);

        $reconciliation->evaluateExtractionItem($owner, $item);
    }

    expect(Transaction::query()->where('user_id', $owner->id)->count())->toBe(5);
});

it('preserves two same-source identical-looking transactions with different balance_after and links cross-source reference duplicates', function (): void {
    $owner = User::factory()->create();
    $reconciliation = app(ReconciliationService::class);

    $doc = Document::query()->create([
        'user_id' => $owner->id,
        'original_filename' => 'coffee-dup.pdf',
        'storage_disk' => 'documents',
        'storage_path' => 'owner-1/coffee-dup.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 1024,
        'checksum_sha256' => hash('sha256', 'coffee-dup-pdf'),
        'document_type' => DocumentType::BankStatement,
        'status' => DocumentStatus::Extracted,
    ]);

    $result = ExtractionResult::query()->create([
        'user_id' => $owner->id,
        'document_id' => $doc->id,
        'provider' => 'gemini',
        'model' => 'gemini-2.5-flash',
        'validation_status' => ExtractionValidationStatus::Valid,
        'processed_at' => now(),
    ]);

    $first = ExtractionItem::query()->create([
        'extraction_result_id' => $result->id,
        'user_id' => $owner->id,
        'transaction_type' => 'expense',
        'transaction_date' => '2026-12-20',
        'amount' => '25000.00',
        'currency' => 'IDR',
        'description' => 'Kopi Kenangan',
        'reference' => null,
        'raw_item_json' => ['balance_after' => '500000.00'],
        'confidence' => '0.9500',
    ]);

    $second = ExtractionItem::query()->create([
        'extraction_result_id' => $result->id,
        'user_id' => $owner->id,
        'transaction_type' => 'expense',
        'transaction_date' => '2026-12-20',
        'amount' => '25000.00',
        'currency' => 'IDR',
        'description' => 'Kopi Kenangan',
        'reference' => null,
        'raw_item_json' => ['balance_after' => '475000.00'],
        'confidence' => '0.9500',
    ]);

    $m1 = $reconciliation->evaluateExtractionItem($owner, $first);
    $m2 = $reconciliation->evaluateExtractionItem($owner, $second);

    expect($m1->match_type)->toBe(ReconciliationMatchType::NewCandidate)
        ->and($m2->match_type)->toBe(ReconciliationMatchType::NewCandidate)
        ->and(Transaction::query()->where('user_id', $owner->id)->count())->toBe(2);

    // Cross-source: same transaction with same reference in email AND PDF links instead of duplicating.
    $emailItem = ExtractionItem::query()->create([
        'extraction_result_id' => $result->id,
        'user_id' => $owner->id,
        'transaction_type' => 'expense',
        'transaction_date' => '2026-12-21',
        'amount' => '99000.00',
        'currency' => 'IDR',
        'description' => 'Cloud Hosting',
        'reference' => 'SHARED-REF-777',
        'confidence' => '0.9500',
    ]);
    $mEmail = $reconciliation->evaluateExtractionItem($owner, $emailItem);

    $doc2 = Document::query()->create([
        'user_id' => $owner->id,
        'original_filename' => 'statement-overlap.pdf',
        'storage_disk' => 'documents',
        'storage_path' => 'owner-1/statement-overlap.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 2048,
        'checksum_sha256' => hash('sha256', 'statement-overlap-pdf'),
        'document_type' => DocumentType::BankStatement,
        'status' => DocumentStatus::Extracted,
    ]);
    $result2 = ExtractionResult::query()->create([
        'user_id' => $owner->id,
        'document_id' => $doc2->id,
        'provider' => 'gemini',
        'model' => 'gemini-2.5-flash',
        'validation_status' => ExtractionValidationStatus::Valid,
        'processed_at' => now(),
    ]);
    $pdfItem = ExtractionItem::query()->create([
        'extraction_result_id' => $result2->id,
        'user_id' => $owner->id,
        'transaction_type' => 'expense',
        'transaction_date' => '2026-12-21',
        'amount' => '99000.00',
        'currency' => 'IDR',
        'description' => 'Cloud Hosting',
        'reference' => 'SHARED-REF-777',
        'confidence' => '0.9500',
    ]);
    $mPdf = $reconciliation->evaluateExtractionItem($owner, $pdfItem);

    expect($mPdf->match_type)->toBe(ReconciliationMatchType::ExactDuplicate)
        ->and($mPdf->matched_transaction_id)->toBe($mEmail->matched_transaction_id)
        ->and(Transaction::query()->where('user_id', $owner->id)->count())->toBe(3)
        ->and(TransactionSource::query()->where('transaction_id', $mEmail->matched_transaction_id)->where('source_type', 'extraction_item')->count())->toBe(2);
});

it('isolates spoofed display names, discovered providers, and rejected senders without creating trusted accounts', function (): void {
    $this->seed(SenderRegistrySeeder::class);

    $owner = User::factory()->create();
    $resolver = app(EmailAccountResolver::class);
    $reconciliation = app(ReconciliationService::class);

    $conn = ConnectedAccount::query()->create([
        'user_id' => $owner->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Owner Gmail',
        'email_address' => 'owner@example.test',
        'status' => ConnectionStatus::Active,
    ]);

    // 1. Spoofed display name claiming to be BCA from an unmatched domain -> suspicious, no account.
    $spoofMsg = SourceMessage::query()->create([
        'connected_account_id' => $conn->id,
        'external_message_id' => 'spoof-bca-1',
        'sender' => 'BCA Alert <security@phish-bca-verify.example>',
        'subject' => 'Transaksi Berhasil Rp 500.000',
        'payload_hash' => hash('sha256', 'spoof-bca-1'),
        'processing_status' => SourceMessageStatus::Queued,
    ]);

    expect($resolver->resolveForMessage($owner, $spoofMsg))->toBeNull()
        ->and($resolver->trustStatusForMessage($spoofMsg))->toBe(SenderRegistry::TRUST_SUSPICIOUS)
        ->and($resolver->isUntrustedMessage($spoofMsg))->toBeTrue()
        ->and(FinancialAccount::query()->forOwner($owner)->count())->toBe(0);

    $spoofRegistry = SenderRegistry::query()->where('slug', 'phish-bca-verifyexample')->first();
    expect($spoofRegistry)->not->toBeNull()
        ->and($spoofRegistry?->trust_status)->toBe(SenderRegistry::TRUST_SUSPICIOUS)
        ->and($spoofRegistry?->is_active)->toBeFalse();

    // 2. Untrusted item routed to ReconciliationService stays in NeedsReview (0 counted transactions).
    $er = ExtractionResult::query()->create([
        'user_id' => $owner->id,
        'source_message_id' => $spoofMsg->id,
        'provider' => 'gemini',
        'model' => 'gemini-2.5-flash',
        'validation_status' => ExtractionValidationStatus::Valid,
        'processed_at' => now(),
    ]);
    $item = ExtractionItem::query()->create([
        'extraction_result_id' => $er->id,
        'user_id' => $owner->id,
        'transaction_type' => 'expense',
        'transaction_date' => '2026-12-25',
        'amount' => '500000.00',
        'currency' => 'IDR',
        'description' => 'Suspicious charge',
        'confidence' => '0.9000',
    ]);

    $match = $reconciliation->evaluateExtractionItem($owner, $item, null, null, true);
    expect($match->status)->toBe(ReconciliationMatchStatus::NeedsReview)
        ->and($match->matched_transaction_id)->toBeNull()
        ->and(Transaction::query()->where('user_id', $owner->id)->count())->toBe(0);

    // 3. Rejected sender cannot be silently reactivated to trusted.
    $spoofRegistry?->markRejected($owner, 'Confirmed phishing');
    expect(fn () => $spoofRegistry?->markTrusted($owner, 'Attempt reactivate'))
        ->toThrow(DomainException::class);

    // Repeated discovery stays rejected and does not create an account.
    expect($resolver->resolveForMessage($owner, $spoofMsg))->toBeNull()
        ->and($spoofRegistry?->fresh()?->trust_status)->toBe(SenderRegistry::TRUST_REJECTED)
        ->and(FinancialAccount::query()->forOwner($owner)->count())->toBe(0);
});

it('never silently collapses two identical same-source purchases lacking reference and balance_after', function (): void {
    $owner = User::factory()->create();
    $reconciliation = app(ReconciliationService::class);

    $doc = Document::query()->create([
        'user_id' => $owner->id,
        'original_filename' => 'parking-no-ref.pdf',
        'storage_disk' => 'documents',
        'storage_path' => 'owner-1/parking-no-ref.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 1024,
        'checksum_sha256' => hash('sha256', 'parking-no-ref-pdf'),
        'document_type' => DocumentType::BankStatement,
        'status' => DocumentStatus::Extracted,
    ]);

    $result = ExtractionResult::query()->create([
        'user_id' => $owner->id,
        'document_id' => $doc->id,
        'provider' => 'gemini',
        'model' => 'gemini-2.5-flash',
        'validation_status' => ExtractionValidationStatus::Valid,
        'processed_at' => now(),
    ]);

    $a = ExtractionItem::query()->create([
        'extraction_result_id' => $result->id,
        'user_id' => $owner->id,
        'transaction_type' => 'expense',
        'transaction_date' => '2026-12-20',
        'amount' => '15000.00',
        'currency' => 'IDR',
        'description' => 'Parkir',
        'reference' => null,
        'confidence' => '0.9000',
    ]);

    $b = ExtractionItem::query()->create([
        'extraction_result_id' => $result->id,
        'user_id' => $owner->id,
        'transaction_type' => 'expense',
        'transaction_date' => '2026-12-20',
        'amount' => '15000.00',
        'currency' => 'IDR',
        'description' => 'Parkir',
        'reference' => null,
        'confidence' => '0.9000',
    ]);

    $mA = $reconciliation->evaluateExtractionItem($owner, $a);
    $mB = $reconciliation->evaluateExtractionItem($owner, $b);

    expect($mA->match_type)->toBe(ReconciliationMatchType::NewCandidate)
        ->and($mB->match_type)->not->toBe(ReconciliationMatchType::ExactDuplicate);
});

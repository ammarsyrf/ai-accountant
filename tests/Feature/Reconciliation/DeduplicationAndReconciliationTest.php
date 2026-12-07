<?php

declare(strict_types=1);

use App\Domains\AI\Enums\ExtractionValidationStatus;
use App\Domains\AI\Models\ExtractionItem;
use App\Domains\AI\Models\ExtractionResult;
use App\Domains\Documents\Enums\DocumentStatus;
use App\Domains\Documents\Enums\DocumentType;
use App\Domains\Documents\Models\Document;
use App\Domains\Reconciliation\Enums\ReconciliationMatchStatus;
use App\Domains\Reconciliation\Enums\ReconciliationMatchType;
use App\Domains\Reconciliation\Models\ReconciliationMatch;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Models\TransactionSource;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;

function makeExtractionItemForOwner(User $owner, array $overrides = []): ExtractionItem
{
    $doc = Document::query()->create([
        'user_id' => $owner->id,
        'original_filename' => 'receipt.pdf',
        'storage_disk' => 'documents',
        'storage_path' => 'owner-1/'.uniqid().'.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 1024,
        'checksum_sha256' => $overrides['checksum'] ?? hash('sha256', uniqid('', true)),
        'document_type' => DocumentType::Receipt,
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

    return ExtractionItem::query()->create([
        'extraction_result_id' => $result->id,
        'user_id' => $owner->id,
        'transaction_type' => $overrides['transaction_type'] ?? 'expense',
        'merchant' => $overrides['merchant'] ?? 'Coffee Shop',
        'transaction_date' => $overrides['transaction_date'] ?? '2026-12-07',
        'amount' => $overrides['amount'] ?? '50000.00',
        'currency' => $overrides['currency'] ?? 'IDR',
        'description' => $overrides['description'] ?? 'Coffee receipt',
        'reference' => $overrides['reference'] ?? null,
        'confidence' => '0.9500',
    ]);
}

it('deduplicates exact reference evidence without creating duplicate transactions and stays idempotent', function (): void {
    $owner = User::factory()->create();

    $existing = app(TransactionService::class)->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-07',
        'description' => 'Hosting invoice',
        'amount' => '350000.00',
        'external_reference' => 'INV-2026-100',
    ]);

    $item = makeExtractionItemForOwner($owner, [
        'amount' => '350000.00',
        'reference' => 'INV-2026-100',
    ]);

    $this->actingAs($owner)
        ->postJson("/api/v1/reconciliation/extraction-items/{$item->id}/evaluate")
        ->assertCreated()
        ->assertJsonPath('data.item.match_type', ReconciliationMatchType::ExactDuplicate->value)
        ->assertJsonPath('data.item.status', ReconciliationMatchStatus::AutoMatched->value)
        ->assertJsonPath('data.item.matched_transaction_id', $existing->id);

    // Idempotent retry
    $this->actingAs($owner)
        ->postJson("/api/v1/reconciliation/extraction-items/{$item->id}/evaluate")
        ->assertCreated()
        ->assertJsonPath('data.item.matched_transaction_id', $existing->id);

    expect(Transaction::query()->where('user_id', $owner->id)->count())->toBe(1)
        ->and(TransactionSource::query()->where('transaction_id', $existing->id)->where('source_type', 'extraction_item')->count())->toBe(1);
});

it('holds ambiguous fuzzy matches in review queue and allows creating separate recurring transactions', function (): void {
    $owner = User::factory()->create();

    $existing = app(TransactionService::class)->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-06',
        'description' => 'Morning coffee',
        'amount' => '45000.00',
    ]);

    $fuzzyItem = makeExtractionItemForOwner($owner, [
        'amount' => '45000.00',
        'transaction_date' => '2026-12-07',
        'merchant' => 'Kopi Kenangan',
        'reference' => null,
    ]);

    $response = $this->actingAs($owner)
        ->postJson("/api/v1/reconciliation/extraction-items/{$fuzzyItem->id}/evaluate")
        ->assertCreated()
        ->assertJsonPath('data.item.match_type', ReconciliationMatchType::FuzzySimilarity->value)
        ->assertJsonPath('data.item.status', ReconciliationMatchStatus::NeedsReview->value)
        ->assertJsonPath('data.item.matched_transaction_id', $existing->id);

    $matchId = $response->json('data.item.id');

    // Held match has not created a second transaction yet
    expect(Transaction::query()->where('user_id', $owner->id)->count())->toBe(1);

    // User confirms it is a separate legitimate purchase
    $this->actingAs($owner)
        ->postJson("/api/v1/reconciliation/matches/{$matchId}/create-new")
        ->assertOk()
        ->assertJsonPath('data.item.status', ReconciliationMatchStatus::Resolved->value);

    expect(Transaction::query()->where('user_id', $owner->id)->count())->toBe(2);
});

it('creates candidate transaction when no match exists and blocks cross-owner access', function (): void {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    $uniqueItem = makeExtractionItemForOwner($owner, [
        'amount' => '125000.00',
        'reference' => 'INV-UNIQ-1',
    ]);

    $this->actingAs($intruder)
        ->postJson("/api/v1/reconciliation/extraction-items/{$uniqueItem->id}/evaluate")
        ->assertForbidden();

    $this->actingAs($owner)
        ->postJson("/api/v1/reconciliation/extraction-items/{$uniqueItem->id}/evaluate")
        ->assertCreated()
        ->assertJsonPath('data.item.match_type', ReconciliationMatchType::NewCandidate->value)
        ->assertJsonPath('data.item.status', ReconciliationMatchStatus::Resolved->value);

    $match = ReconciliationMatch::query()->firstOrFail();

    $this->actingAs($intruder)
        ->postJson("/api/v1/reconciliation/matches/{$match->id}/reject")
        ->assertForbidden();

    $this->actingAs($owner)
        ->get('/reconciliation')
        ->assertOk();
});

<?php

declare(strict_types=1);

use App\Domains\AI\Enums\ExtractionValidationStatus;
use App\Domains\AI\Models\AiUsageLog;
use App\Domains\AI\Models\ExtractionItem;
use App\Domains\AI\Models\ExtractionResult;
use App\Domains\Documents\Enums\DocumentStatus;
use App\Domains\Documents\Enums\DocumentType;
use App\Domains\Documents\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function createExtractedDoc(User $owner, string $text, DocumentType $type = DocumentType::Invoice): Document
{
    return Document::query()->create([
        'user_id' => $owner->id,
        'original_filename' => 'invoice.pdf',
        'storage_disk' => 'documents',
        'storage_path' => 'owner-1/invoice.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 1024,
        'checksum_sha256' => hash('sha256', $text.uniqid('', true)),
        'document_type' => $type,
        'status' => DocumentStatus::Extracted,
        'extracted_text' => $text,
        'extracted_at' => now(),
    ]);
}

it('extracts and validates structured transaction candidates via Gemini with secret redaction', function (): void {
    config([
        'ai.enabled' => true,
        'ai.gemini.api_key' => 'test-gemini-key',
        'ai.gemini.model' => 'gemini-2.5-flash',
        'ai.gemini.max_retries' => 0,
    ]);

    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            [
                                'text' => json_encode([
                                    'transaction_type' => 'expense',
                                    'merchant' => 'Example Hosting',
                                    'transaction_date' => '2026-12-05',
                                    'amount' => '350000.00',
                                    'currency' => 'IDR',
                                    'description' => 'Monthly hosting subscription',
                                    'payment_status' => 'paid',
                                    'payment_method' => 'bank_transfer',
                                    'reference' => 'INV-2026-001',
                                    'tax_amount' => null,
                                    'fee_amount' => null,
                                    'suggested_category' => 'Hosting & Server',
                                    'confidence' => 0.97,
                                ], JSON_THROW_ON_ERROR),
                            ],
                        ],
                    ],
                ],
            ],
            'usageMetadata' => [
                'promptTokenCount' => 120,
                'candidatesTokenCount' => 65,
                'totalTokenCount' => 185,
            ],
        ], 200),
    ]);

    $owner = User::factory()->create();
    $doc = createExtractedDoc($owner, 'Invoice INV-2026-001 IDR 350000.00 Bearer secret_tok_999');

    $this->actingAs($owner)
        ->postJson("/api/v1/ai/documents/{$doc->id}/extract")
        ->assertCreated()
        ->assertJsonPath('data.item.provider', 'gemini')
        ->assertJsonPath('data.item.validation_status', 'valid')
        ->assertJsonPath('data.item.items.0.amount', '350000.00')
        ->assertJsonPath('data.item.items.0.merchant', 'Example Hosting');

    Http::assertSent(function ($request): bool {
        $body = json_encode($request->data());

        return is_string($body)
            && str_contains($body, 'Bearer [REDACTED]')
            && ! str_contains($body, 'secret_tok_999');
    });

    expect(ExtractionItem::query()->count())->toBe(1)
        ->and((int) AiUsageLog::query()->where('user_id', $owner->id)->sum('total_tokens'))->toBe(185);
});

it('rejects invalid schema payloads from AI without creating extraction items', function (): void {
    config([
        'ai.enabled' => true,
        'ai.gemini.api_key' => 'test-gemini-key',
        'ai.gemini.model' => 'gemini-2.5-flash',
        'ai.gemini.max_retries' => 0,
    ]);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode([
                            'transaction_type' => 'expense',
                            'amount' => '-50.00',
                            'currency' => 'XYZ',
                            'transaction_date' => 'not-a-date',
                        ], JSON_THROW_ON_ERROR),
                    ]],
                ],
            ]],
        ], 200),
    ]);

    $owner = User::factory()->create();
    $doc = createExtractedDoc($owner, 'Corrupted invoice');

    $this->actingAs($owner)
        ->postJson("/api/v1/ai/documents/{$doc->id}/extract")
        ->assertCreated()
        ->assertJsonPath('data.item.validation_status', 'invalid');

    $result = ExtractionResult::query()->firstOrFail();
    expect($result->validation_status)->toBe(ExtractionValidationStatus::Invalid)
        ->and($result->validation_errors)->not->toBeEmpty()
        ->and(ExtractionItem::query()->count())->toBe(0);
});

it('handles AI disabled mode with deterministic fallback and safe skip', function (): void {
    config([
        'ai.enabled' => false,
        'ai.gemini.api_key' => null,
    ]);

    $owner = User::factory()->create();
    $structuredDoc = createExtractedDoc($owner, 'Invoice INV-2026-009 tanggal 2026-12-06 nominal Rp 150.000,00');
    $unstructuredDoc = createExtractedDoc($owner, 'Catatan tanpa nominal angka');

    $this->actingAs($owner)
        ->postJson("/api/v1/ai/documents/{$structuredDoc->id}/extract")
        ->assertCreated()
        ->assertJsonPath('data.item.provider', 'deterministic')
        ->assertJsonPath('data.item.validation_status', 'valid')
        ->assertJsonPath('data.item.items.0.amount', '150000.00')
        ->assertJsonPath('data.item.items.0.payment_status', null);

    $this->actingAs($owner)
        ->postJson("/api/v1/ai/documents/{$unstructuredDoc->id}/extract")
        ->assertCreated()
        ->assertJsonPath('data.item.validation_status', 'skipped_ai_disabled')
        ->assertJsonPath('data.item.error_code', 'AI_DISABLED');
});

it('recovers safely from provider rate limits and enforces daily budget + owner isolation', function (): void {
    config([
        'ai.enabled' => true,
        'ai.gemini.api_key' => 'test-gemini-key',
        'ai.gemini.model' => 'gemini-2.5-flash',
        'ai.gemini.max_retries' => 0,
        'ai.fallback.enabled' => false,
        'ai.budget.daily_request_limit' => 1,
    ]);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(['error' => 'rate limit'], 429),
    ]);

    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $doc = createExtractedDoc($owner, 'Invoice IDR 200000');

    // First call hits 429 rate limit -> recorded cleanly as failed without crashing
    $this->actingAs($owner)
        ->postJson("/api/v1/ai/documents/{$doc->id}/extract")
        ->assertCreated()
        ->assertJsonPath('data.item.validation_status', 'failed')
        ->assertJsonPath('data.item.error_code', 'RATE_LIMITED');

    // Second call hits daily_request_limit = 1 -> blocked by budget guard
    $this->actingAs($owner)
        ->postJson("/api/v1/ai/documents/{$doc->id}/extract")
        ->assertCreated()
        ->assertJsonPath('data.item.validation_status', 'failed')
        ->assertJsonPath('data.item.error_code', 'QUOTA_EXCEEDED');

    // Cross-owner isolation
    $this->actingAs($intruder)
        ->postJson("/api/v1/ai/documents/{$doc->id}/extract")
        ->assertForbidden();

    $this->actingAs($intruder)
        ->getJson('/api/v1/ai/extractions')
        ->assertOk()
        ->assertJsonCount(0, 'data.items');
});

<?php

declare(strict_types=1);

use App\Domains\AI\Enums\ExtractionValidationStatus;
use App\Domains\AI\Models\ExtractionItem;
use App\Domains\AI\Services\AiExtractionPipelineService;
use App\Domains\AI\Services\ExtractionSchemaValidator;
use App\Domains\Documents\Enums\DocumentStatus;
use App\Domains\Documents\Enums\DocumentType;
use App\Domains\Documents\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function createStatementDoc(User $owner, string $text): Document
{
    return Document::query()->create([
        'user_id' => $owner->id,
        'original_filename' => 'e-statement.pdf',
        'storage_disk' => 'documents',
        'storage_path' => 'owner-1/e-statement.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 4096,
        'checksum_sha256' => hash('sha256', $text.uniqid('', true)),
        'document_type' => DocumentType::BankStatement,
        'status' => DocumentStatus::Extracted,
        'extracted_text' => $text,
        'extracted_at' => now(),
    ]);
}

it('extracts 50 distinct transactions including debit/credit and identical descriptions with different references', function (): void {
    config([
        'ai.enabled' => true,
        'ai.gemini.api_key' => 'test-key',
        'ai.gemini.model' => 'gemini-2.5-flash',
        'ai.gemini.max_retries' => 0,
        'ai.gemini.chunk_max_chars' => 50000,
    ]);

    $rows = [];
    for ($i = 1; $i <= 50; $i++) {
        $rows[] = [
            'direction' => $i % 5 === 0 ? 'credit' : 'debit',
            'merchant' => 'Coffee Shop',
            'transaction_date' => sprintf('2026-12-%02d', (($i - 1) % 28) + 1),
            'amount' => sprintf('%d.00', 10000 + $i),
            'currency' => 'IDR',
            'description' => 'Coffee Purchase',
            'reference_number' => sprintf('REF-%04d', $i),
            'category' => $i % 5 === 0 ? 'Other Income' : 'Food & Groceries',
            'balance_after' => '500000.00',
            'confidence' => 0.94,
        ];
    }

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode(['transactions' => $rows], JSON_THROW_ON_ERROR),
                    ]],
                ],
            ]],
            'usageMetadata' => ['promptTokenCount' => 400, 'candidatesTokenCount' => 800, 'totalTokenCount' => 1200],
        ], 200),
    ]);

    $owner = User::factory()->create();
    $doc = createStatementDoc($owner, 'Bank statement with 50 rows');

    $result = app(AiExtractionPipelineService::class)->extractFromDocument($owner, $doc);

    expect($result->validation_status)->toBe(ExtractionValidationStatus::Valid)
        ->and($result->items)->toHaveCount(50)
        ->and($result->items->where('transaction_type', 'income'))->toHaveCount(10)
        ->and($result->items->where('transaction_type', 'expense'))->toHaveCount(40)
        ->and(ExtractionItem::query()->where('user_id', $owner->id)->count())->toBe(50);
});

it('chunks long statements, deduplicates overlapping boundary rows, and preserves valid items on partial chunk failure', function (): void {
    config([
        'ai.enabled' => true,
        'ai.gemini.api_key' => 'test-key',
        'ai.gemini.model' => 'gemini-2.5-flash',
        'ai.gemini.max_retries' => 0,
        'ai.gemini.chunk_max_chars' => 500,
        'ai.gemini.chunk_overlap_lines' => 2,
    ]);

    $lines = [];
    for ($i = 1; $i <= 20; $i++) {
        $lines[] = "2026-12-{$i} | Merchant Line Item Number {$i} Description Padding Text | IDR 15000.00";
    }
    $longText = implode("\n", $lines);

    $chunks = app(AiExtractionPipelineService::class)->chunkText($longText, 500, 2);
    expect(count($chunks))->toBeGreaterThanOrEqual(2);

    $callCount = 0;
    Http::fake(function () use (&$callCount) {
        $callCount++;
        if ($callCount === 1) {
            return Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'transactions' => [
                                    ['transaction_type' => 'expense', 'transaction_date' => '2026-12-01', 'amount' => '15000.00', 'currency' => 'IDR', 'description' => 'Row A', 'reference' => 'R1', 'confidence' => 0.9],
                                    ['transaction_type' => 'expense', 'transaction_date' => '2026-12-02', 'amount' => '25000.00', 'currency' => 'IDR', 'description' => 'Boundary Row', 'reference' => 'RB', 'confidence' => 0.9],
                                ],
                            ], JSON_THROW_ON_ERROR),
                        ]],
                    ],
                ]],
            ], 200);
        }

        if ($callCount === 2) {
            return Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'transactions' => [
                                    // Overlapping boundary duplicate from chunk 1 -> must be deduped!
                                    ['transaction_type' => 'expense', 'transaction_date' => '2026-12-02', 'amount' => '25000.00', 'currency' => 'IDR', 'description' => 'Boundary Row', 'reference' => 'RB', 'confidence' => 0.9],
                                    ['transaction_type' => 'expense', 'transaction_date' => '2026-12-03', 'amount' => '35000.00', 'currency' => 'IDR', 'description' => 'Row C', 'reference' => 'R3', 'confidence' => 0.9],
                                ],
                            ], JSON_THROW_ON_ERROR),
                        ]],
                    ],
                ]],
            ], 200);
        }

        // Simulate failure on chunk 3 -> items from chunks 1 & 2 MUST survive.
        return Http::response(['error' => ['status' => 'UNAVAILABLE']], 503);
    });

    $owner = User::factory()->create();
    $doc = createStatementDoc($owner, $longText);

    $result = app(AiExtractionPipelineService::class)->extractFromDocument($owner, $doc);

    expect($result->validation_status)->toBe(ExtractionValidationStatus::Valid)
        ->and($result->items)->toHaveCount(3)
        ->and($result->items->pluck('reference')->all())->toBe(['R1', 'RB', 'R3']);
});

it('validates all 14 supported currencies, normalizes symbols without float drift, and rejects unknown currencies', function (): void {
    $validator = app(ExtractionSchemaValidator::class);

    $allCurrencies = ['IDR', 'USD', 'SGD', 'EUR', 'GBP', 'JPY', 'MYR', 'AUD', 'THB', 'HKD', 'CAD', 'CHF', 'CNY', 'KRW'];
    foreach ($allCurrencies as $code) {
        $check = $validator->validate([
            'transaction_type' => 'expense',
            'amount' => '12345.67',
            'currency' => $code,
            'transaction_date' => '2026-12-25',
            'description' => "Test {$code}",
        ]);
        expect($check['valid'])->toBeTrue()
            ->and($check['normalized']['currency'])->toBe($code)
            ->and($check['normalized']['amount'])->toBe('12345.67');
    }

    // Symbol aliases
    expect($validator->normalizeCurrency('Rp'))->toBe('IDR')
        ->and($validator->normalizeCurrency('$'))->toBe('USD')
        ->and($validator->normalizeCurrency('€'))->toBe('EUR')
        ->and($validator->normalizeCurrency('£'))->toBe('GBP')
        ->and($validator->normalizeCurrency('฿'))->toBe('THB')
        ->and($validator->normalizeCurrency('₩'))->toBe('KRW');

    // Unknown currency must fail explicitly, NEVER silently default to IDR.
    $invalid = $validator->validate([
        'transaction_type' => 'expense',
        'amount' => '100.00',
        'currency' => 'ZZZ',
    ]);
    expect($invalid['valid'])->toBeFalse()
        ->and(implode(' ', $invalid['errors']))->toContain('ZZZ');
});

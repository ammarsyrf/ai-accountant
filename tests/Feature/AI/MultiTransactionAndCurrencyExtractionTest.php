<?php

declare(strict_types=1);

use App\Domains\AI\Enums\ExtractionValidationStatus;
use App\Domains\AI\Exceptions\AiProviderException;
use App\Domains\AI\Models\ExtractionItem;
use App\Domains\AI\Models\ExtractionResult;
use App\Domains\AI\Providers\GeminiProvider;
use App\Domains\AI\Services\AiExtractionPipelineService;
use App\Domains\AI\Services\ExtractionSchemaValidator;
use App\Domains\Documents\Enums\DocumentStatus;
use App\Domains\Documents\Enums\DocumentType;
use App\Domains\Documents\Models\Document;
use App\Domains\Ingestion\DTOs\FetchedEmailMessage;
use App\Domains\Ingestion\Enums\SourceMessageStatus;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Ingestion\Services\EmailRelevanceFilter;
use App\Domains\Ingestion\Services\EmailTransactionProcessor;
use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Reconciliation\Enums\ReconciliationMatchStatus;
use App\Domains\Reconciliation\Services\ReconciliationService;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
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

it('preserves same-day identical transactions without reference numbers (different balance_after and null balance_after)', function (): void {
    config([
        'ai.enabled' => true,
        'ai.gemini.api_key' => 'test-key',
        'ai.gemini.model' => 'gemini-2.5-flash',
        'ai.gemini.max_retries' => 0,
        'ai.gemini.chunk_max_chars' => 50000,
    ]);

    $rows = [
        [
            'transaction_type' => 'expense',
            'transaction_date' => '2026-12-20',
            'amount' => '25000.00',
            'currency' => 'IDR',
            'description' => 'Kopi Kenangan',
            'reference_number' => null,
            'balance_after' => '500000.00',
            'confidence' => 0.92,
        ],
        [
            'transaction_type' => 'expense',
            'transaction_date' => '2026-12-20',
            'amount' => '25000.00',
            'currency' => 'IDR',
            'description' => 'Kopi Kenangan',
            'reference_number' => null,
            'balance_after' => '475000.00',
            'confidence' => 0.92,
        ],
        [
            'transaction_type' => 'expense',
            'transaction_date' => '2026-12-20',
            'amount' => '15000.00',
            'currency' => 'IDR',
            'description' => 'Parkir',
            'reference_number' => null,
            'balance_after' => null,
            'confidence' => 0.90,
        ],
        [
            'transaction_type' => 'expense',
            'transaction_date' => '2026-12-20',
            'amount' => '15000.00',
            'currency' => 'IDR',
            'description' => 'Parkir',
            'reference_number' => null,
            'balance_after' => null,
            'confidence' => 0.90,
        ],
    ];

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode(['transactions' => $rows], JSON_THROW_ON_ERROR),
                    ]],
                ],
            ]],
        ], 200),
    ]);

    $owner = User::factory()->create();
    $doc = createStatementDoc($owner, 'Statement with duplicate-looking coffee and parking rows');

    $result = app(AiExtractionPipelineService::class)->extractFromDocument($owner, $doc);

    expect($result->validation_status)->toBe(ExtractionValidationStatus::Valid)
        ->and($result->items)->toHaveCount(4);
});

it('is idempotent when extractFromDocument is retried after a complete valid extraction', function (): void {
    config([
        'ai.enabled' => true,
        'ai.gemini.api_key' => 'test-key',
        'ai.gemini.model' => 'gemini-2.5-flash',
        'ai.gemini.max_retries' => 0,
    ]);

    $calls = 0;
    Http::fake(function () use (&$calls) {
        $calls++;

        return Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode([
                            'transactions' => [[
                                'transaction_type' => 'expense',
                                'transaction_date' => '2026-12-21',
                                'amount' => '50000.00',
                                'currency' => 'IDR',
                                'description' => 'Single Row',
                                'reference_number' => 'REF-IDEM-1',
                                'confidence' => 0.95,
                            ]],
                        ], JSON_THROW_ON_ERROR),
                    ]],
                ],
            ]],
        ], 200);
    });

    $owner = User::factory()->create();
    $doc = createStatementDoc($owner, 'Idempotent statement');
    $pipeline = app(AiExtractionPipelineService::class);

    $first = $pipeline->extractFromDocument($owner, $doc);
    $second = $pipeline->extractFromDocument($owner, $doc);

    expect($calls)->toBe(1)
        ->and($second->id)->toBe($first->id)
        ->and(ExtractionResult::query()->where('document_id', $doc->id)->count())->toBe(1)
        ->and(ExtractionItem::query()->where('extraction_result_id', $first->id)->count())->toBe(1);
});

it('re-extracts a source message whose previous extraction had PARTIAL_CHUNK_FAILURE', function (): void {
    config([
        'ai.enabled' => true,
        'ai.gemini.api_key' => 'test-key',
        'ai.gemini.model' => 'gemini-2.5-flash',
        'ai.gemini.max_retries' => 0,
    ]);

    $owner = User::factory()->create();
    $connected = ConnectedAccount::query()->create([
        'user_id' => $owner->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Owner Gmail',
        'email_address' => 'owner@example.test',
        'status' => ConnectionStatus::Active,
    ]);

    $message = SourceMessage::query()->create([
        'connected_account_id' => $connected->id,
        'external_message_id' => 'msg-partial-retry',
        'sender' => 'alerts@unknown-bank.test',
        'subject' => 'Monthly Statement',
        'body_encrypted' => 'Statement details with two rows',
        'payload_hash' => hash('sha256', 'msg-partial-retry'),
        'processing_status' => SourceMessageStatus::Queued,
    ]);

    $partialResult = ExtractionResult::query()->create([
        'user_id' => $owner->id,
        'source_message_id' => $message->id,
        'provider' => 'gemini',
        'model' => 'gemini-2.5-flash',
        'prompt_version' => 'v2',
        'schema_version' => '2.0',
        'validation_status' => ExtractionValidationStatus::Valid,
        'error_code' => 'PARTIAL_CHUNK_FAILURE',
        'processed_at' => now(),
    ]);

    ExtractionItem::query()->create([
        'extraction_result_id' => $partialResult->id,
        'user_id' => $owner->id,
        'transaction_type' => 'expense',
        'transaction_date' => '2026-12-20',
        'amount' => '10000.00',
        'currency' => 'IDR',
        'validation_status' => 'valid',
    ]);

    $reExtractCalls = 0;
    Http::fake(function () use (&$reExtractCalls) {
        $reExtractCalls++;

        return Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode([
                            'transactions' => [[
                                'transaction_type' => 'expense',
                                'transaction_date' => '2026-12-20',
                                'amount' => '10000.00',
                                'currency' => 'IDR',
                                'description' => 'Recovered Row',
                                'reference_number' => 'REC-1',
                                'confidence' => 0.95,
                            ]],
                        ], JSON_THROW_ON_ERROR),
                    ]],
                ],
            ]],
        ], 200);
    });

    $processed = app(EmailTransactionProcessor::class)->processQueuedForAccount($connected);

    expect($processed)->toBe(1)
        ->and($reExtractCalls)->toBe(1)
        ->and(ExtractionResult::query()->where('source_message_id', $message->id)->count())->toBe(2);
});

it('hardens GeminiProvider with header auth, TIMEOUT wrapping, and selective retries', function (): void {
    config([
        'ai.enabled' => true,
        'ai.gemini.api_key' => 'secret-header-key',
        'ai.gemini.model' => 'gemini-2.5-flash',
        'ai.gemini.max_retries' => 2,
        'ai.gemini.timeout_seconds' => 5,
    ]);

    $provider = new GeminiProvider;

    // 1. Sends x-goog-api-key header, never ?key= in URL
    $capturedUrl = null;
    $capturedHeader = null;
    Http::fake(function ($request) use (&$capturedUrl, &$capturedHeader) {
        $capturedUrl = $request->url();
        $capturedHeader = $request->header('x-goog-api-key');

        return Http::response([
            'candidates' => [[
                'content' => ['parts' => [['text' => json_encode(['transactions' => []], JSON_THROW_ON_ERROR)]]],
            ]],
        ], 200);
    });

    $provider->extractStructured('empty doc');
    expect($capturedUrl)->not->toContain('?key=')
        ->and($capturedHeader)->toBe(['secret-header-key']);

    // 2. Does NOT retry HTTP 400
    Http::swap(new Factory);
    $attempts400 = 0;
    Http::fake(function () use (&$attempts400) {
        $attempts400++;

        return Http::response(['error' => ['message' => 'bad request']], 400);
    });
    expect(fn () => $provider->extractStructured('bad'))
        ->toThrow(AiProviderException::class);
    expect($attempts400)->toBe(1);

    // 3. Retries HTTP 503
    Http::swap(new Factory);
    $attempts503 = 0;
    Http::fake(function () use (&$attempts503) {
        $attempts503++;

        return Http::response(['error' => ['message' => 'unavailable']], 503);
    });
    expect(fn () => $provider->extractStructured('busy'))
        ->toThrow(AiProviderException::class);
    expect($attempts503)->toBe(2);

    // 4. Wraps ConnectionException as AiProviderException('TIMEOUT')
    Http::swap(new Factory);
    Http::fake(fn () => throw new ConnectionException('cURL error 28: timed out'));
    try {
        $provider->extractStructured('slow');
        expect(false)->toBeTrue();
    } catch (AiProviderException $e) {
        expect($e->errorCode)->toBe('TIMEOUT');
    }
});

it('prevents RM substring false positives in EmailRelevanceFilter while accepting RM and SFr amounts', function (): void {
    $filter = app(EmailRelevanceFilter::class);

    $falsePositive = new FetchedEmailMessage(
        externalMessageId: 'fp-rm-1',
        threadId: 'fp-rm-1',
        sender: 'noreply@randomsite.example',
        subject: 'Payment notification',
        receivedAt: CarbonImmutable::now(),
        snippet: 'Please confirm 12345 as your booking number',
        body: 'Please confirm 12345 as your booking number.',
    );

    $validRm = new FetchedEmailMessage(
        externalMessageId: 'ok-rm-1',
        threadId: 'ok-rm-1',
        sender: 'alerts@malaybank.example',
        subject: 'Payment receipt',
        receivedAt: CarbonImmutable::now(),
        snippet: 'Total RM 120.00',
        body: 'Payment receipt: Total RM 120.00',
    );

    $validSfr = new FetchedEmailMessage(
        externalMessageId: 'ok-sfr-1',
        threadId: 'ok-sfr-1',
        sender: 'alerts@swissbank.example',
        subject: 'Payment receipt',
        receivedAt: CarbonImmutable::now(),
        snippet: 'Total SFr 120.00',
        body: 'Payment receipt: Total SFr 120.00',
    );

    expect($filter->isRelevant($falsePositive))->toBeFalse()
        ->and($filter->isRelevant($validRm))->toBeTrue()
        ->and($filter->isRelevant($validSfr))->toBeTrue();
});

it('routes ambiguous currency symbols like bare yen into NeedsReview without creating a transaction', function (): void {
    config([
        'ai.enabled' => true,
        'ai.gemini.api_key' => 'test-key',
        'ai.gemini.model' => 'gemini-2.5-flash',
        'ai.gemini.max_retries' => 0,
    ]);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode([
                            'transactions' => [[
                                'transaction_type' => 'expense',
                                'transaction_date' => '2026-12-22',
                                'amount' => '1280.00',
                                'currency' => '¥',
                                'description' => 'Receipt with bare yen symbol',
                                'reference_number' => 'YEN-AMB-1',
                                'confidence' => 0.90,
                            ]],
                        ], JSON_THROW_ON_ERROR),
                    ]],
                ],
            ]],
        ], 200),
    ]);

    $owner = User::factory()->create();
    $doc = createStatementDoc($owner, 'Receipt ¥1280');
    $result = app(AiExtractionPipelineService::class)->extractFromDocument($owner, $doc);
    $item = $result->items->first();

    expect($item)->not->toBeNull()
        ->and($item->raw_item_json['_currency_ambiguous'] ?? false)->toBeTrue()
        ->and($item->raw_item_json['_raw_currency'] ?? null)->toBe('¥');

    $match = app(ReconciliationService::class)->evaluateExtractionItem($owner, $item);

    expect($match->status)->toBe(ReconciliationMatchStatus::NeedsReview)
        ->and($match->matched_transaction_id)->toBeNull()
        ->and(Transaction::query()->where('user_id', $owner->id)->count())->toBe(0);
});

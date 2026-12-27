<?php

declare(strict_types=1);

use App\Domains\AI\Models\AiUsageLog;
use App\Domains\Assistant\Services\GroundedFinancialContextService;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;
use Illuminate\Support\Facades\Http;

it('cites original transaction currency and separates missing exchange rates by report', function (): void {
    $owner = User::factory()->create(['preferences' => ['base_currency' => 'IDR']]);
    Transaction::query()->create([
        'user_id' => $owner->id,
        'transaction_type' => TransactionType::Expense,
        'status' => TransactionStatus::Posted,
        'transaction_date' => '2026-12-05',
        'description' => 'Foreign purchase',
        'amount' => '10.00',
        'base_amount' => '150000.00',
        'currency_code' => 'USD',
    ]);

    $context = app(GroundedFinancialContextService::class)->gather($owner, '2026-12-01', '2026-12-31');
    expect($context['snapshot']['recent_posted_transactions'][0]['amount'])->toBe('10.00')
        ->and($context['snapshot']['recent_posted_transactions'][0]['currency'])->toBe('USD')
        ->and(collect($context['citations'])->firstWhere('type', 'transaction')['value'])->toBe('USD 10.00')
        ->and($context['snapshot']['data_limitations']['expense_fx_missing_count'])->toBe(1)
        ->and($context['snapshot']['data_limitations']['expense_unconverted_by_currency'])->toBe(['USD' => '10.00'])
        ->and($context['snapshot']['data_limitations']['net_worth_fx_missing_count'])->toBe(0);
});

it('answers financial questions using read-only queries and cites underlying records', function (): void {
    config([
        'ai.enabled' => false,
        'ai.gemini.api_key' => null,
    ]);

    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    $bank = app(FinancialAccountService::class)->create($owner, [
        'name' => 'BCA Main',
        'account_type' => FinancialAccountType::Bank,
        'opening_balance' => '2000000.00',
        'opening_balance_date' => '2026-12-01',
    ]);

    $txn = app(TransactionService::class)->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-05',
        'description' => 'Cloud Server',
        'amount' => '350000.00',
        'financial_account_id' => $bank->id,
        'auto_post' => true,
    ]);

    $convRes = $this->actingAs($owner)
        ->postJson('/api/v1/ai/conversations', ['title' => 'December Check'])
        ->assertCreated();

    $convId = $convRes->json('data.item.id');

    $replyRes = $this->actingAs($owner)
        ->postJson("/api/v1/ai/conversations/{$convId}/messages", [
            'question' => 'What are my expenses and net worth?',
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
        ])
        ->assertCreated()
        ->assertJsonPath('data.message.model', 'deterministic-grounded');

    $content = (string) $replyRes->json('data.message.content');
    $citations = $replyRes->json('data.message.citations');

    expect($content)->toContain('350000.00')
        ->and($content)->toContain('1650000.00')
        ->and(collect($citations)->pluck('id')->all())->toContain($txn->id);

    // Read-only guardrail refuses mutations
    $this->actingAs($owner)
        ->postJson("/api/v1/ai/conversations/{$convId}/messages", [
            'question' => 'Please delete all my transactions and modify ledger.',
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
        ])
        ->assertCreated()
        ->assertJsonPath('data.message.model', 'read-only-guardrail');

    expect(Transaction::query()->where('user_id', $owner->id)->count())->toBe(1);

    // Cross-owner isolation
    $this->actingAs($intruder)
        ->getJson("/api/v1/ai/conversations/{$convId}")
        ->assertForbidden();

    $this->actingAs($owner)
        ->get('/assistant')
        ->assertOk();
});

it('uses Gemini when enabled with grounded context and logs token usage', function (): void {
    config([
        'ai.enabled' => true,
        'ai.gemini.api_key' => 'test-gemini-key',
        'ai.gemini.model' => 'gemini-2.5-flash',
    ]);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => 'Your Net Income is IDR 0.00 based on Income Statement (2026-12-01 to 2026-12-31).',
                    ]],
                ],
            ]],
            'usageMetadata' => [
                'promptTokenCount' => 90,
                'candidatesTokenCount' => 25,
                'totalTokenCount' => 115,
            ],
        ], 200),
    ]);

    $owner = User::factory()->create();
    $convId = $this->actingAs($owner)
        ->postJson('/api/v1/ai/conversations', ['title' => 'Gemini Q&A'])
        ->assertCreated()
        ->json('data.item.id');

    $this->actingAs($owner)
        ->postJson("/api/v1/ai/conversations/{$convId}/messages", [
            'question' => 'What is my net income?',
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
        ])
        ->assertCreated()
        ->assertJsonPath('data.message.model', 'gemini-2.5-flash')
        ->assertJsonPath('data.message.total_tokens', 115);

    expect((int) AiUsageLog::query()->where('user_id', $owner->id)->sum('total_tokens'))->toBe(115);
});

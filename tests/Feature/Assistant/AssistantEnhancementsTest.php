<?php

declare(strict_types=1);

use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Assistant\Services\FinancialAssistantService;
use App\Domains\Assistant\Services\GroundedFinancialContextService;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

it('parses income commands and matches owner account hints for quick expense drafts', function (): void {
    $owner = User::factory()->create();
    app(AccountingBootstrapper::class)->bootstrapOwner($owner);
    $jago = FinancialAccount::query()->create([
        'user_id' => $owner->id,
        'chart_of_account_id' => ChartOfAccount::query()->forOwner($owner)->where('code', '1120')->value('id'),
        'name' => 'Bank Jago',
        'institution' => 'Jago',
        'account_type' => FinancialAccountType::Bank,
        'currency_code' => 'IDR',
        'opening_balance' => '0.00',
        'is_active' => true,
    ]);

    $assistant = app(FinancialAssistantService::class);
    $conv = $assistant->createConversation($owner, 'Quick Entry');

    $assistant->ask($owner, $conv, 'beli bensin 50k pakai jago');
    $assistant->ask($owner, $conv, 'terima gaji 5jt');

    $expense = Transaction::query()->forOwner($owner)->where('description', 'bensin')->first();
    $income = Transaction::query()->forOwner($owner)->where('description', 'gaji')->first();

    expect($expense)->not->toBeNull();
    expect($expense->transaction_type)->toBe(TransactionType::Expense);
    expect($expense->amount)->toBe('50000.00');
    expect($expense->financial_account_id)->toBe($jago->id);
    expect($expense->status)->not->toBe(TransactionStatus::Posted);

    expect($income)->not->toBeNull();
    expect($income->transaction_type)->toBe(TransactionType::Income);
    expect($income->amount)->toBe('5000000.00');
    expect($income->status)->not->toBe(TransactionStatus::Posted);
});

it('falls back to OpenRouter when Gemini returns 429 in assistant chat and includes bills/anomalies/redaction', function (): void {
    Config::set('ai.enabled', true);
    Config::set('ai.gemini.api_key', 'test-gemini-key');
    Config::set('ai.gemini.model', 'gemini-2.5-flash');
    Config::set('ai.fallback.enabled', true);
    Config::set('ai.fallback.provider', 'openrouter');
    Config::set('ai.fallback.api_key', 'test-openrouter-key');
    Config::set('ai.fallback.base_url', 'https://openrouter.ai/api/v1');
    Config::set('ai.fallback.model', 'openrouter/auto');

    $owner = User::factory()->create();
    expect(GroundedFinancialContextService::redactText('key sk-1234567890abcdef and card 4111222233334444'))
        ->toBe('key [REDACTED_KEY] and card [REDACTED_NUMBER]');

    $grounded = app(GroundedFinancialContextService::class)->gather($owner, '2026-12-01', '2026-12-31');
    expect($grounded['snapshot'])->toHaveKeys(['previous_period_expenses', 'upcoming_bills', 'overdue_bills', 'anomalies']);

    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response(['error' => 'rate limited'], 429),
        'https://openrouter.ai/api/v1/chat/completions' => Http::response([
            'choices' => [[
                'message' => ['content' => 'Pengeluaran bulan ini Rp 0 berdasarkan laporan.'],
            ]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 8, 'total_tokens' => 18],
        ], 200),
    ]);

    $assistant = app(FinancialAssistantService::class);
    $conv = $assistant->createConversation($owner, 'Fallback Test');
    $result = $assistant->ask($owner, $conv, 'Tagihan apa yang akan jatuh tempo?');

    expect($result['assistant_message']->model)->toBe('openrouter:openrouter/auto');
    expect($result['assistant_message']->content)->toContain('Rp 0');
});

it('exports owner-scoped CSV safely and protects assistant conversation deletion', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    Transaction::query()->create([
        'user_id' => $owner->id,
        'transaction_type' => TransactionType::Expense,
        'status' => TransactionStatus::Confirmed,
        'transaction_date' => '2026-12-25',
        'description' => '=SUM(A1)',
        'amount' => '12000.00',
        'currency_code' => 'IDR',
    ]);
    Transaction::query()->create([
        'user_id' => $other->id,
        'transaction_type' => TransactionType::Expense,
        'status' => TransactionStatus::Confirmed,
        'transaction_date' => '2026-12-25',
        'description' => 'Other User Secret',
        'amount' => '99000.00',
        'currency_code' => 'IDR',
    ]);

    $response = $this->actingAs($owner)->get('/transactions/export.csv')->assertOk();
    $csv = $response->streamedContent();
    expect($csv)->toContain("'=SUM(A1)");
    expect($csv)->not->toContain('Other User Secret');

    $assistant = app(FinancialAssistantService::class);
    $conv = $assistant->createConversation($owner, 'Private Thread');

    $this->actingAs($other)->delete("/assistant/conversations/{$conv->id}")->assertForbidden();
    $this->actingAs($owner)->delete("/assistant/conversations/{$conv->id}")->assertRedirect();
    expect($conv->fresh())->toBeNull();
});

it('supports yesterday date, transfer drafts, and undo of the latest unposted draft', function (): void {
    $owner = User::factory()->create();
    app(AccountingBootstrapper::class)->bootstrapOwner($owner);
    $bcaCoa = ChartOfAccount::query()->forOwner($owner)->where('code', '1120')->value('id');
    $walletCoa = ChartOfAccount::query()->forOwner($owner)->where('code', '1130')->value('id');

    $bca = FinancialAccount::query()->create([
        'user_id' => $owner->id,
        'chart_of_account_id' => $bcaCoa,
        'name' => 'BCA Utama',
        'institution' => 'BCA',
        'account_type' => FinancialAccountType::Bank,
        'currency_code' => 'IDR',
        'opening_balance' => '500000.00',
        'is_active' => true,
    ]);
    $gopay = FinancialAccount::query()->create([
        'user_id' => $owner->id,
        'chart_of_account_id' => $walletCoa,
        'name' => 'GoPay',
        'institution' => 'GoPay',
        'account_type' => FinancialAccountType::EWallet,
        'currency_code' => 'IDR',
        'opening_balance' => '0.00',
        'is_active' => true,
    ]);

    $assistant = app(FinancialAssistantService::class);
    $conv = $assistant->createConversation($owner, 'Advanced Commands');

    $assistant->ask($owner, $conv, 'beli bakso 25k kemarin');
    $bakso = Transaction::query()->forOwner($owner)->where('description', 'bakso')->first();
    expect($bakso)->not->toBeNull();
    expect($bakso->transaction_date->toDateString())->toBe(now($owner->timezone ?: 'Asia/Jakarta')->subDay()->toDateString());

    $assistant->ask($owner, $conv, 'top up gopay 100k dari bca');
    $transfer = Transaction::query()->forOwner($owner)->where('transaction_type', TransactionType::Transfer)->first();
    expect($transfer)->not->toBeNull();
    expect($transfer->amount)->toBe('100000.00');
    expect($transfer->financial_account_id)->toBe($bca->id);
    expect($transfer->destination_financial_account_id)->toBe($gopay->id);

    $assistant->ask($owner, $conv, 'batal');
    expect($transfer->fresh())->toBeNull();
    expect($bakso->fresh())->not->toBeNull();
});

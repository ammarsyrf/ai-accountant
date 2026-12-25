<?php

declare(strict_types=1);

use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

it('exposes anomalies and transfer candidates on /reconciliation and links internal transfers safely', function (): void {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $accounts = app(FinancialAccountService::class);
    $txns = app(TransactionService::class);

    $bca = $accounts->create($owner, ['name' => 'BCA', 'account_type' => FinancialAccountType::Bank]);
    $gopay = $accounts->create($owner, ['name' => 'GoPay', 'account_type' => FinancialAccountType::EWallet]);

    $out = $txns->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-20',
        'description' => 'Top Up GoPay',
        'amount' => '150000.00',
        'financial_account_id' => $bca->id,
    ]);
    $in = $txns->createManual($owner, [
        'transaction_type' => TransactionType::Income,
        'transaction_date' => '2026-12-20',
        'description' => 'Top Up masuk',
        'amount' => '150000.00',
        'financial_account_id' => $gopay->id,
    ]);

    $this->actingAs($owner)->get('/reconciliation')->assertOk()->assertInertia(fn ($page) => $page
        ->has('anomalies')
        ->has('transferCandidates', 1));

    $this->actingAs($intruder)->post('/reconciliation/transfers/link', [
        'outgoing_id' => $out->id,
        'incoming_id' => $in->id,
    ])->assertNotFound();

    $this->actingAs($owner)->post('/reconciliation/transfers/link', [
        'outgoing_id' => $out->id,
        'incoming_id' => $in->id,
    ])->assertRedirect();

    expect($out->fresh()->transaction_type)->toBe(TransactionType::Transfer)
        ->and($in->fresh()->transaction_type)->toBe(TransactionType::Transfer);
});

it('detects recurring bills, updates status with owner isolation, and exposes props on /planning', function (): void {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $txns = app(TransactionService::class);

    $txns->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-10-20',
        'description' => 'Biznet',
        'amount' => '400000.00',
        'merchant_name' => 'Biznet',
    ]);
    $txns->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-11-20',
        'description' => 'Biznet',
        'amount' => '400000.00',
        'merchant_name' => 'Biznet',
    ]);

    $this->actingAs($owner)->post('/planning/bills/detect')->assertRedirect();

    $billId = (int) DB::table('recurring_bills')->where('user_id', $owner->id)->value('id');
    expect($billId)->toBeGreaterThan(0);

    $this->actingAs($intruder)->patch("/planning/bills/{$billId}", ['status' => 'paid'])->assertForbidden();

    $this->actingAs($owner)->patch("/planning/bills/{$billId}", ['status' => 'paid'])->assertRedirect();
    expect(DB::table('recurring_bills')->where('id', $billId)->value('status'))->toBe('paid');

    $this->actingAs($owner)->get('/planning')->assertOk()->assertInertia(fn ($page) => $page
        ->has('recurringBills', 1)
        ->has('userRules'));
});

it('deduplicates Telegram webhook retries by update_id and dispatches Bot API reply', function (): void {
    Cache::flush();
    $owner = User::factory()->create();

    config([
        'services.telegram.bot_token' => 'fake-bot-token',
        'services.telegram.webhook_secret' => 'tg-secret-e2e',
        'services.telegram.owner_chat_id' => '555666777',
        'services.telegram.owner_user_id' => $owner->id,
    ]);

    Http::fake([
        'https://api.telegram.org/botfake-bot-token/sendMessage' => Http::response(['ok' => true], 200),
    ]);

    $payload = [
        'update_id' => 987654321,
        'message' => ['chat' => ['id' => '555666777'], 'text' => 'Berapa pengeluaran bulan ini?'],
    ];

    $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'tg-secret-e2e'])
        ->postJson('/api/v1/assistant/telegram/webhook', $payload)
        ->assertOk()
        ->assertJsonPath('ok', true);

    $telegramCalls = fn () => Http::recorded(fn ($req) => str_contains($req->url(), 'api.telegram.org/botfake-bot-token/sendMessage'))->count();
    expect($telegramCalls())->toBe(1);

    // Retry with same update_id must be ignored idempotently without sending a 2nd reply.
    $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'tg-secret-e2e'])
        ->postJson('/api/v1/assistant/telegram/webhook', $payload)
        ->assertOk()
        ->assertJsonPath('duplicate', true);

    expect($telegramCalls())->toBe(1);
});

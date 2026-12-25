<?php

declare(strict_types=1);

use App\Domains\Accounting\Services\FxRateService;
use App\Models\User;

it('enforces fail-closed auth and owner allowlist on the private Telegram assistant webhook', function (): void {
    $owner = User::factory()->create();

    config([
        'services.telegram.webhook_secret' => 'tg-secret-token',
        'services.telegram.owner_chat_id' => '999888777',
        'services.telegram.owner_user_id' => $owner->id,
    ]);

    // Missing/wrong secret -> 403
    $this->postJson('/api/v1/assistant/telegram/webhook', [
        'message' => ['chat' => ['id' => '999888777'], 'text' => 'Berapa pengeluaran bulan ini?'],
    ])->assertForbidden();

    // Valid secret, wrong sender -> 403
    $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'tg-secret-token'])
        ->postJson('/api/v1/assistant/telegram/webhook', [
            'message' => ['chat' => ['id' => '111222333'], 'text' => 'Berapa saldo?'],
        ])->assertForbidden();

    // Valid secret + verified owner -> grounded reply
    $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'tg-secret-token'])
        ->postJson('/api/v1/assistant/telegram/webhook', [
            'message' => ['chat' => ['id' => '999888777'], 'text' => 'Bulan ini pengeluaran gw berapa?'],
        ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonStructure(['ok', 'reply']);
});

it('converts historical FX amounts using exact decimal arithmetic and never invents missing rates', function (): void {
    $fx = app(FxRateService::class);
    $fx->recordRate('USD', 'IDR', '16250.500000', '2026-12-20', 'manual');

    $converted = $fx->convert('10.00', 'USD', 'IDR', '2026-12-25');
    expect($converted)->not->toBeNull()
        ->and($converted['original_amount'])->toBe('10.00')
        ->and($converted['converted_amount'])->toBe('162505.00')
        ->and($converted['rate'])->toBe('16250.500000')
        ->and($converted['rate_date'])->toBe('2026-12-20');

    // Identity conversion
    $same = $fx->convert('150000.00', 'IDR', 'IDR', '2026-12-25');
    expect($same['converted_amount'])->toBe('150000.00')
        ->and($same['source'])->toBe('identity');

    // Missing pair/date -> returns null, never fabricates a rate
    expect($fx->convert('10.00', 'EUR', 'IDR', '2026-12-25'))->toBeNull();
});

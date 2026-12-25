<?php

declare(strict_types=1);

use App\Domains\Wealth\Services\InvestmentPortfolioService;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

it('tracks investment buy/sell average cost, fees, dividends, realized and unrealized P/L with exact decimals', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $portfolio = app(InvestmentPortfolioService::class);

    // Buy 100 units @ 10000 + fee 1500 => cost basis 1,001,500 => avg_cost 10,015.000000
    $this->actingAs($owner)->post('/wealth/investments/transactions', [
        'symbol' => 'BBCA',
        'name' => 'Bank Central Asia',
        'asset_class' => 'stock',
        'currency_code' => 'IDR',
        'transaction_type' => 'buy',
        'transaction_date' => '2026-12-01',
        'units' => '100',
        'unit_price' => '10000',
        'fee_amount' => '1500',
    ])->assertRedirect();

    $holdings = $portfolio->portfolioForOwner($owner);
    expect($holdings)->toHaveCount(1)
        ->and($holdings[0]['units'])->toBe('100.000000')
        ->and($holdings[0]['avg_cost'])->toBe('10015.000000')
        ->and($holdings[0]['latest_price'])->toBeNull()
        ->and($holdings[0]['unrealized_gain_loss'])->toBeNull(); // never invent price!

    $holdingId = $holdings[0]['id'];

    // Sell 40 units @ 11000 - fee 1000 => proceeds 439,000 - cost 400,600 => realized = +38,400.00
    $this->actingAs($owner)->post('/wealth/investments/transactions', [
        'symbol' => 'BBCA',
        'currency_code' => 'IDR',
        'transaction_type' => 'sell',
        'transaction_date' => '2026-12-10',
        'units' => '40',
        'unit_price' => '11000',
        'fee_amount' => '1000',
    ])->assertRedirect();

    // Dividend 12,000 gross - 0 fee
    $this->actingAs($owner)->post('/wealth/investments/transactions', [
        'symbol' => 'BBCA',
        'currency_code' => 'IDR',
        'transaction_type' => 'dividend',
        'transaction_date' => '2026-12-15',
        'gross_amount' => '12000',
    ])->assertRedirect();

    // Cross-owner cannot update price
    $this->actingAs($other)->post("/wealth/investments/holdings/{$holdingId}/price", [
        'price' => '999999',
        'price_date' => '2026-12-25',
    ])->assertSessionHasErrors('investment');

    // Manual price update 12,000 => 60 units * 12,000 = 720,000; cost = 60 * 10,015 = 600,900; unrealized = 119,100.00
    $this->actingAs($owner)->post("/wealth/investments/holdings/{$holdingId}/price", [
        'price' => '12000',
        'price_date' => '2026-12-25',
        'price_source' => 'manual',
    ])->assertRedirect();

    $after = $portfolio->portfolioForOwner($owner)[0];
    expect($after['units'])->toBe('60.000000')
        ->and($after['realized_gain_loss'])->toBe('38400.00')
        ->and($after['total_dividends'])->toBe('12000.00')
        ->and($after['total_fees'])->toBe('2500.00')
        ->and($after['market_value'])->toBe('720000.00')
        ->and($after['unrealized_gain_loss'])->toBe('119100.00')
        ->and($after['price_source'])->toBe('manual');

    $this->actingAs($owner)->get('/wealth')->assertOk()->assertInertia(fn ($page) => $page
        ->has('investmentPortfolio', 1));
});

it('manages historical FX rates and returns unavailable when a rate is missing', function (): void {
    $owner = User::factory()->create();

    $this->actingAs($owner)->post('/accounting/fx-rates', [
        'base_currency' => 'USD',
        'quote_currency' => 'IDR',
        'rate' => '16000.50',
        'rate_date' => '2026-12-20',
    ])->assertRedirect();

    $this->actingAs($owner)->getJson('/accounting/fx-rates/preview?amount=10&from=USD&to=IDR&date=2026-12-25')
        ->assertOk()
        ->assertJsonPath('available', true)
        ->assertJsonPath('data.converted_amount', '160005.00');

    $this->actingAs($owner)->getJson('/accounting/fx-rates/preview?amount=10&from=EUR&to=IDR&date=2026-12-25')
        ->assertOk()
        ->assertJsonPath('available', false);

    $this->actingAs($owner)->get('/accounting')->assertOk()->assertInertia(fn ($page) => $page
        ->has('fxRates', 1));
});

it('updates user locale between id and en and rejects unsupported locales', function (): void {
    $owner = User::factory()->create(['locale' => 'id']);

    $this->actingAs($owner)->post('/settings/locale', ['locale' => 'en'])
        ->assertRedirect()
        ->assertSessionHas('status', 'Language preference updated to English.');
    expect($owner->fresh()->locale)->toBe('en');

    $this->actingAs($owner)->post('/settings/locale', ['locale' => 'id'])
        ->assertRedirect()
        ->assertSessionHas('status', 'Preferensi bahasa berhasil diperbarui ke Bahasa Indonesia.');
    expect($owner->fresh()->locale)->toBe('id');

    $this->actingAs($owner)->post('/settings/locale', ['locale' => 'xx'])
        ->assertSessionHasErrors('locale');
});

it('runs Telegram daily summary command as safe no-op when unset and dispatches when configured', function (): void {
    config([
        'services.telegram.bot_token' => '',
        'services.telegram.owner_chat_id' => '',
        'services.telegram.owner_user_id' => 0,
    ]);
    expect(Artisan::call('accountant:telegram-daily-summary'))->toBe(0);

    $owner = User::factory()->create();
    config([
        'services.telegram.bot_token' => 'fake-daily-token',
        'services.telegram.owner_chat_id' => '444555666',
        'services.telegram.owner_user_id' => $owner->id,
    ]);
    Http::fake([
        'https://api.telegram.org/botfake-daily-token/sendMessage' => Http::response(['ok' => true], 200),
    ]);

    expect(Artisan::call('accountant:telegram-daily-summary'))->toBe(0);
    Http::assertSentCount(1);
});

<?php

declare(strict_types=1);

use App\Domains\Wealth\Services\InvestmentPortfolioService;
use App\Models\User;

it('shares baseCurrency and supportedCurrencies across Inertia pages and keeps locale independent', function (): void {
    $owner = User::factory()->create(['locale' => 'en', 'preferences' => ['base_currency' => 'SGD']]);

    $this->actingAs($owner)->get('/accounting')->assertOk()->assertInertia(fn ($page) => $page
        ->where('baseCurrency', 'SGD')
        ->where('auth.user.locale', 'en')
        ->has('supportedCurrencies', 14));
});

it('updates holding valuation via inline price endpoint and refreshes unrealized P&L and total return', function (): void {
    $owner = User::factory()->create();
    $portfolio = app(InvestmentPortfolioService::class);

    $holding = $portfolio->recordTransaction($owner, [
        'symbol' => 'ASII',
        'name' => 'Astra International',
        'asset_class' => 'stock',
        'currency_code' => 'IDR',
        'transaction_type' => 'buy',
        'transaction_date' => '2026-12-01',
        'units' => '50',
        'unit_price' => '5000',
        'fee_amount' => '500',
    ]);

    expect($portfolio->portfolioForOwner($owner)[0]['unrealized_gain_loss'])->toBeNull();

    $this->actingAs($owner)->post("/wealth/investments/holdings/{$holding['id']}/price", [
        'price' => '6000',
        'price_date' => '2026-12-25',
        'price_source' => 'manual',
    ])->assertRedirect();

    $updated = $portfolio->portfolioForOwner($owner)[0];
    // Cost basis: 250,500 | Market value: 300,000 | Unrealized: +49,500 | Total return: +49,500
    expect($updated['market_value'])->toBe('300000.00')
        ->and($updated['unrealized_gain_loss'])->toBe('49500.00')
        ->and($updated['total_return'])->toBe('49500.00')
        ->and($updated['price_source'])->toBe('manual')
        ->and($updated['latest_price_date'])->toBe('2026-12-25');
});

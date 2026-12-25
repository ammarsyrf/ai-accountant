<?php

declare(strict_types=1);

use App\Domains\Wealth\Services\InvestmentPortfolioService;
use App\Models\User;

it('computes total_return, exposes investment transaction history, and blocks selling more units than held', function (): void {
    $owner = User::factory()->create();
    $portfolio = app(InvestmentPortfolioService::class);

    $holding = $portfolio->recordTransaction($owner, [
        'symbol' => 'TLKM',
        'name' => 'Telkom Indonesia',
        'asset_class' => 'stock',
        'currency_code' => 'IDR',
        'transaction_type' => 'buy',
        'transaction_date' => '2026-12-01',
        'units' => '100',
        'unit_price' => '3000',
        'fee_amount' => '1000',
    ]);

    expect(fn () => $portfolio->recordTransaction($owner, [
        'symbol' => 'TLKM',
        'currency_code' => 'IDR',
        'transaction_type' => 'sell',
        'transaction_date' => '2026-12-05',
        'units' => '200',
        'unit_price' => '3500',
    ]))->toThrow(\InvalidArgumentException::class);

    $portfolio->recordTransaction($owner, [
        'symbol' => 'TLKM',
        'currency_code' => 'IDR',
        'transaction_type' => 'dividend',
        'transaction_date' => '2026-12-10',
        'gross_amount' => '15000',
    ]);

    $portfolio->updatePrice($owner, (int) $holding['id'], '3500', '2026-12-25', 'imported');

    $summary = $portfolio->portfolioForOwner($owner)[0];
    // Cost basis: 301,000 | Market value: 350,000 | Unrealized: +49,000 | Dividend: +15,000 | Total return: +64,000
    expect($summary['total_return'])->toBe('64000.00')
        ->and($summary['price_source'])->toBe('imported');

    $history = $portfolio->transactionHistoryForOwner($owner);
    expect($history)->toHaveCount(2)
        ->and($history[0]['transaction_type'])->toBe('dividend')
        ->and($history[1]['transaction_type'])->toBe('buy');

    $this->actingAs($owner)->get('/wealth')->assertOk()->assertInertia(fn ($page) => $page
        ->has('investmentPortfolio', 1)
        ->has('investmentTransactions', 2));
});

it('persists base_currency preference independently of locale and rejects unsupported currencies', function (): void {
    $owner = User::factory()->create(['locale' => 'id', 'preferences' => []]);

    $this->actingAs($owner)->post('/settings/currency', ['base_currency' => 'USD'])
        ->assertRedirect();

    $owner->refresh();
    expect($owner->preferences['base_currency'] ?? null)->toBe('USD')
        ->and($owner->locale)->toBe('id');

    $this->actingAs($owner)->post('/settings/currency', ['base_currency' => 'ZZZ'])
        ->assertStatus(422);
});

<?php

declare(strict_types=1);

use App\Domains\Accounting\Services\FxRateService;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\TransactionService;
use App\Http\Resources\Transactions\TransactionResource;
use App\Models\User;
use Illuminate\Http\Request;

it('attaches historical FX conversion metadata on TransactionResource without overwriting original amount or currency', function (): void {
    $owner = User::factory()->create(['preferences' => ['base_currency' => 'IDR']]);
    $fx = app(FxRateService::class);
    $fx->recordRate('USD', 'IDR', '16000.000000', '2026-12-10', 'manual');
    $fx->recordRate('USD', 'IDR', '16500.000000', '2026-12-25', 'manual');

    // Create a historical USD transaction dated 2026-12-12 -> MUST use 16,000 (not today's 16,500!)
    $txn = Transaction::query()->create([
        'user_id' => $owner->id,
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-12',
        'description' => 'Cloud SaaS',
        'amount' => '25.00',
        'currency_code' => 'USD',
        'status' => 'confirmed',
    ]);

    $req = Request::create('/transactions', 'GET');
    $req->setUserResolver(fn () => $owner);

    $payload = TransactionResource::make($txn)->resolve($req);
    expect($payload['amount'])->toBe('25.00')
        ->and($payload['currency_code'])->toBe('USD')
        ->and($payload['base_currency'])->toBe('IDR')
        ->and($payload['converted_amount'])->toBe('400000.00')
        ->and($payload['fx_rate'])->toBe('16000.000000')
        ->and($payload['fx_rate_date'])->toBe('2026-12-10')
        ->and($payload['fx_unavailable'])->toBeFalse();

    // Missing FX pair (EUR -> IDR) -> fx_unavailable = true, converted_amount = null, NEVER 0.00!
    $eurTxn = Transaction::query()->create([
        'user_id' => $owner->id,
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-12',
        'description' => 'EU Tool',
        'amount' => '10.00',
        'currency_code' => 'EUR',
        'status' => 'confirmed',
    ]);
    $eurPayload = TransactionResource::make($eurTxn)->resolve($req);
    expect($eurPayload['amount'])->toBe('10.00')
        ->and($eurPayload['currency_code'])->toBe('EUR')
        ->and($eurPayload['converted_amount'])->toBeNull()
        ->and($eurPayload['fx_rate'])->toBeNull()
        ->and($eurPayload['fx_unavailable'])->toBeTrue();

    // Same currency (IDR -> IDR) -> no double conversion, rate = 1.000000
    $idrTxn = app(TransactionService::class)->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-12',
        'description' => 'Makan siang',
        'amount' => '50000.00',
    ]);
    $idrPayload = TransactionResource::make($idrTxn)->resolve($req);
    expect($idrPayload['converted_amount'])->toBe('50000.00')
        ->and($idrPayload['fx_rate'])->toBe('1.000000')
        ->and($idrPayload['fx_unavailable'])->toBeFalse();
});

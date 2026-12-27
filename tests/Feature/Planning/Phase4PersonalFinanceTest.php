<?php

declare(strict_types=1);

use App\Domains\Planning\Services\RecurringBillService;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Category;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\TransactionBootstrapper;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('detects recurring bills into existing recurring_bills table with exact decimal averages', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));
    $owner = User::factory()->create();
    $txns = app(TransactionService::class);
    $service = app(RecurringBillService::class);

    $txns->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-10-25',
        'description' => 'IndiHome',
        'amount' => '350000.00',
        'merchant_name' => 'IndiHome',
    ]);
    $txns->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-11-25',
        'description' => 'IndiHome',
        'amount' => '370000.00',
        'merchant_name' => 'IndiHome',
    ]);

    expect($service->detectAndSync($owner))->toBe(1);

    $bill = DB::table('recurring_bills')->where('user_id', $owner->id)->first();
    expect($bill)->not->toBeNull()
        ->and($bill->merchant_name)->toBe('IndiHome')
        ->and($bill->average_amount)->toBe('360000.00')
        ->and($bill->status)->toBe('suggested')
        ->and($bill->next_due_date)->toBe('2026-12-26');

    expect($service->upcomingForOwner($owner, 3))->toHaveCount(1);
});

it('does not mix currencies or overwrite confirmed bills during scheduled detection', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 12:00:00', 'Asia/Jakarta'));
    $owner = User::factory()->create();
    foreach ([
        ['Mixed', '2026-10-01', '100.00', 'USD'],
        ['Mixed', '2026-11-01', '200000.00', 'IDR'],
        ['Confirmed', '2026-10-01', '10.00', 'IDR'],
        ['Confirmed', '2026-11-01', '20.00', 'IDR'],
        ['Same day', '2026-11-01', '10.00', 'IDR'],
        ['Same day', '2026-11-01', '20.00', 'IDR'],
        ['Future', '2026-11-01', '10.00', 'IDR'],
        ['Future', '2027-01-01', '20.00', 'IDR'],
    ] as [$description, $date, $amount, $currency]) {
        Transaction::query()->create([
            'user_id' => $owner->id, 'transaction_type' => TransactionType::Expense,
            'status' => TransactionStatus::Confirmed, 'transaction_date' => $date,
            'description' => $description, 'amount' => $amount, 'currency_code' => $currency,
        ]);
    }

    DB::table('recurring_bills')->insert([
        'user_id' => $owner->id, 'merchant_name' => 'Confirmed', 'average_amount' => '777.00',
        'currency' => 'IDR', 'interval_days' => 30, 'next_due_date' => '2026-12-29',
        'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->artisan('accountant:sync-recurring-bills')->assertSuccessful();
    expect(DB::table('recurring_bills')->where('user_id', $owner->id)->count())->toBe(1)
        ->and(DB::table('recurring_bills')->where('merchant_name', 'Confirmed')->value('average_amount'))->toBe('777.00')
        ->and(DB::table('recurring_bills')->where('merchant_name', 'Confirmed')->value('next_due_date'))->toBe('2026-12-29');
});

it('serializes manual and scheduled detection per owner', function (): void {
    $owner = User::factory()->create();
    $lock = Cache::lock('recurring-bills-owner-'.$owner->id, 60);
    expect($lock->get())->toBeTrue();

    try {
        expect(fn () => app(RecurringBillService::class)->detectAndSync($owner))
            ->toThrow(LockTimeoutException::class);
    } finally {
        $lock->release();
    }
});

it('keeps paid cycles closed until a newer transaction creates a suggested cycle', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 12:00:00', 'Asia/Jakarta'));
    $owner = User::factory()->create();
    foreach (['2026-10-01', '2026-11-01'] as $date) {
        Transaction::query()->create([
            'user_id' => $owner->id, 'transaction_type' => TransactionType::Expense,
            'status' => TransactionStatus::Confirmed, 'transaction_date' => $date,
            'description' => 'Subscription', 'amount' => '10.00', 'currency_code' => 'IDR',
        ]);
    }
    $service = app(RecurringBillService::class);
    $service->detectAndSync($owner);
    DB::table('recurring_bills')->where('user_id', $owner->id)->update(['status' => 'paid']);
    $service->detectAndSync($owner);
    expect(DB::table('recurring_bills')->where('user_id', $owner->id)->value('status'))->toBe('paid');

    Transaction::query()->create([
        'user_id' => $owner->id, 'transaction_type' => TransactionType::Expense,
        'status' => TransactionStatus::Confirmed, 'transaction_date' => '2026-12-01',
        'description' => 'Subscription', 'amount' => '10.00', 'currency_code' => 'IDR',
    ]);
    $service->detectAndSync($owner);
    expect(DB::table('recurring_bills')->where('user_id', $owner->id)->value('status'))->toBe('suggested');
});

it('supports owner-scoped CRUD for user_rules and blocks cross-owner access', function (): void {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    app(TransactionBootstrapper::class)->bootstrapOwner($owner);
    $cat = Category::query()->forOwner($owner)->firstOrFail();

    $this->actingAs($owner)->post('/planning/rules', [
        'match_type' => 'merchant',
        'pattern' => 'kopi kenangan',
        'category_id' => $cat->id,
        'priority' => 5,
    ])->assertRedirect();

    $ruleId = (int) DB::table('user_rules')->where('user_id', $owner->id)->value('id');
    expect($ruleId)->toBeGreaterThan(0);

    $this->actingAs($intruder)->put("/planning/rules/{$ruleId}", ['pattern' => 'hacked'])->assertForbidden();
    $this->actingAs($intruder)->delete("/planning/rules/{$ruleId}")->assertForbidden();

    $this->actingAs($owner)->put("/planning/rules/{$ruleId}", ['is_active' => false])->assertRedirect();
    expect((bool) DB::table('user_rules')->where('id', $ruleId)->value('is_active'))->toBeFalse();

    $this->actingAs($owner)->delete("/planning/rules/{$ruleId}")->assertRedirect();
    expect(DB::table('user_rules')->where('id', $ruleId)->exists())->toBeFalse();
});

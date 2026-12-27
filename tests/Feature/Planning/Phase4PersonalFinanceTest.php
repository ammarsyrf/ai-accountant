<?php

declare(strict_types=1);

use App\Domains\Planning\Services\RecurringBillService;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Category;
use App\Domains\Transactions\Services\TransactionBootstrapper;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;
use Carbon\CarbonImmutable;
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

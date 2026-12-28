<?php

declare(strict_types=1);

use App\Domains\Planning\Services\BillReminderDeliveryService;
use App\Domains\Planning\Services\RecurringBillService;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('hides and restores an owned pattern without deleting transactions or re-detecting it', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 12:00:00', 'Asia/Jakarta'));
    $owner = User::factory()->create(['preferences' => ['bill_reminders_enabled' => true, 'bill_reminder_channels' => ['email' => true]]]);
    $other = User::factory()->create();
    foreach (['2026-11-01', '2026-12-01'] as $date) {
        Transaction::query()->create(['user_id' => $owner->id, 'transaction_type' => TransactionType::Expense,
            'status' => TransactionStatus::Confirmed, 'transaction_date' => $date, 'description' => 'Shopee',
            'amount' => '10000', 'currency_code' => 'IDR']);
    }
    $service = app(RecurringBillService::class);
    $service->detectAndSync($owner);
    $id = DB::table('recurring_bills')->where('user_id', $owner->id)->value('id');
    DB::table('recurring_bills')->where('id', $id)->update(['status' => 'paid']);
    $this->actingAs($other)->post("/planning/bills/{$id}/visibility", ['hidden' => true])->assertNotFound();
    $this->actingAs($owner)->post("/planning/bills/{$id}/visibility", ['hidden' => true])->assertRedirect();
    $service->detectAndSync($owner);
    expect(DB::table('recurring_bills')->where('id', $id)->value('status'))->toBe('hidden_paid')
        ->and(DB::table('transactions')->where('user_id', $owner->id)->count())->toBe(2);
    $this->actingAs($owner)->get('/planning')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('recurringBills', 0)->has('hiddenRecurringBills', 1));
    $this->actingAs($owner)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('recurringItems', 0)->has('dueBillReminders', 0));
    $this->actingAs($owner)->post("/planning/bills/{$id}/visibility", ['hidden' => false])->assertRedirect();
    expect(DB::table('recurring_bills')->where('id', $id)->value('status'))->toBe('paid');
});

it('does not deliver an already queued reminder for a hidden pattern', function (): void {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.net', 'mail.mailers.smtp.username' => 'mailer', 'mail.from.address' => 'noreply@example.net']);
    $owner = User::factory()->create(['preferences' => ['bill_reminders_enabled' => true, 'bill_reminder_channels' => ['email' => true]]]);
    $id = DB::table('recurring_bills')->insertGetId(['user_id' => $owner->id, 'merchant_name' => 'Shopee', 'average_amount' => '10000', 'currency' => 'IDR', 'interval_days' => 30, 'next_due_date' => '2027-01-01', 'status' => 'hidden_active', 'created_at' => now(), 'updated_at' => now()]);
    expect(app(BillReminderDeliveryService::class)->shouldDeliver($owner, $id, '2027-01-01', "email:{$id}:2027-01-01"))->toBeFalse();
});

it('deletes an owned hidden pattern without deleting transactions or detecting it again', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 12:00:00', 'Asia/Jakarta'));
    $owner = User::factory()->create();
    $other = User::factory()->create();
    foreach (['2026-11-01', '2026-12-01'] as $date) {
        Transaction::query()->create(['user_id' => $owner->id, 'transaction_type' => TransactionType::Expense,
            'status' => TransactionStatus::Confirmed, 'transaction_date' => $date, 'description' => 'Shopee',
            'amount' => '10000', 'currency_code' => 'IDR']);
    }
    $service = app(RecurringBillService::class);
    $service->detectAndSync($owner);
    $id = DB::table('recurring_bills')->where('user_id', $owner->id)->value('id');
    $this->actingAs($owner)->delete("/planning/bills/{$id}")->assertNotFound();
    $this->actingAs($owner)->post("/planning/bills/{$id}/visibility", ['hidden' => true])->assertRedirect();
    $this->actingAs($other)->delete("/planning/bills/{$id}")->assertNotFound();
    $this->actingAs($owner)->delete("/planning/bills/{$id}")->assertRedirect();
    $service->detectAndSync($owner);
    expect(DB::table('recurring_bills')->where('id', $id)->exists())->toBeFalse()
        ->and(DB::table('recurring_bills')->where('user_id', $owner->id)->count())->toBe(0)
        ->and(DB::table('transactions')->where('user_id', $owner->id)->count())->toBe(2);
    $this->actingAs($owner)->get('/planning')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('recurringBills', 0)->has('hiddenRecurringBills', 0));
    $this->actingAs($owner)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('recurringItems', 0));
});

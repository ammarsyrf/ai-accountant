<?php

declare(strict_types=1);

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('shows only the owner’s unpaid bill estimates in their original currency', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 12:00:00', 'Asia/Jakarta'));
    $owner = User::factory()->create();
    $other = User::factory()->create();

    foreach ([[$owner, 'Unpaid', 'suggested'], [$owner, 'Paid', 'paid'], [$other, 'Private', 'active']] as [$user, $name, $status]) {
        DB::table('recurring_bills')->insert([
            'user_id' => $user->id,
            'merchant_name' => $name,
            'average_amount' => '9.99',
            'currency' => 'USD',
            'interval_days' => 30,
            'next_due_date' => '2027-01-02',
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $this->actingAs($owner)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Foundation/Status')
        ->has('recurringItems', 1)
        ->where('recurringItems.0.name', 'Unpaid')
        ->where('recurringItems.0.currency', 'USD')
        ->where('recurringItems.0.source', 'estimate')
        ->has('dueBillReminders', 1)
        ->where('dueBillReminders.0.name', 'Unpaid')
        ->where('dueBillReminders.0.status', 'upcoming_estimate')
        ->where('dueBillReminders.0.origin', 'pattern_estimate'));
});

it('respects reminder preferences, lead days, cycle dismissal, and owner isolation', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 12:00:00', 'Asia/Jakarta'));
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $soonBillId = DB::table('recurring_bills')->insertGetId([
        'user_id' => $owner->id,
        'merchant_name' => 'Listrik',
        'average_amount' => '250000.00',
        'currency' => 'IDR',
        'interval_days' => 30,
        'next_due_date' => '2026-12-29',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('recurring_bills')->insert([
        'user_id' => $owner->id,
        'merchant_name' => 'Internet',
        'average_amount' => '350000.00',
        'currency' => 'IDR',
        'interval_days' => 30,
        'next_due_date' => '2027-01-06',
        'status' => 'suggested',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Tighten lead days to 3 -> only Listrik (2 days) should appear.
    $this->actingAs($owner)->post('/planning/bills/preferences', [
        'enabled' => true,
        'days' => 3,
    ])->assertRedirect();

    $this->actingAs($owner)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Foundation/Status')
        ->has('dueBillReminders', 1)
        ->where('dueBillReminders.0.name', 'Listrik')
        ->where('dueBillReminders.0.origin', 'confirmed_bill'));

    // Another user cannot dismiss owner's bill.
    $this->actingAs($other)->post("/planning/bills/{$soonBillId}/dismiss", [
        'due_date' => '2026-12-29',
    ])->assertForbidden();

    // Owner dismisses this cycle -> hidden without deleting the bill.
    $this->actingAs($owner)->post("/planning/bills/{$soonBillId}/dismiss", [
        'due_date' => '2026-12-29',
    ])->assertRedirect();

    $this->actingAs($owner)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Foundation/Status')
        ->has('dueBillReminders', 0));

    expect(DB::table('recurring_bills')->where('id', $soonBillId)->exists())->toBeTrue();

    // Advancing next_due_date to next cycle makes it resurface.
    DB::table('recurring_bills')->where('id', $soonBillId)->update(['next_due_date' => '2026-12-30']);
    $this->actingAs($owner)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Foundation/Status')
        ->has('dueBillReminders', 1)
        ->where('dueBillReminders.0.date', '2026-12-30'));

    // Disabling reminders suppresses all items.
    $this->actingAs($owner)->post('/planning/bills/preferences', [
        'enabled' => false,
        'days' => 14,
    ])->assertRedirect();

    $this->actingAs($owner)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Foundation/Status')
        ->has('dueBillReminders', 0));

    $this->artisan('accountant:sync-recurring-bills')->assertSuccessful();
});

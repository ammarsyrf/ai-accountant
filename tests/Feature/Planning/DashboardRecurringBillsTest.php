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
        ->where('dueBillReminders.0.status', 'upcoming_estimate'));
});

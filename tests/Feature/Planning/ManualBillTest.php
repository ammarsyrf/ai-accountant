<?php

declare(strict_types=1);

use App\Domains\Planning\Services\ManualBillService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

it('tracks monthly manual installments without duplicate bills or transactions', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $payload = ['request_key' => (string) Str::uuid(), 'name' => 'Kredivo', 'amount' => '754770', 'first_due_date' => '2027-01-31', 'installments' => 3];
    $this->actingAs($owner)->post('/planning/manual-bills', $payload)->assertRedirect();
    $this->actingAs($owner)->post('/planning/manual-bills', $payload)->assertRedirect();
    expect(DB::table('manual_bills')->where('user_id', $owner->id)->count())->toBe(1);
    $billId = DB::table('manual_bills')->where('user_id', $owner->id)->value('id');
    $bill = app(ManualBillService::class)->forOwner($owner)[0];
    expect(array_column($bill['cycles'], 'due_date'))->toBe(['2027-01-31', '2027-02-28', '2027-03-31']);
    $this->actingAs($other)->post("/planning/manual-bills/{$billId}/pay", ['cycle' => 1])->assertNotFound();
    $this->actingAs($owner)->post("/planning/manual-bills/{$billId}/pay", ['cycle' => 1])->assertRedirect();
    $this->actingAs($owner)->post("/planning/manual-bills/{$billId}/pay", ['cycle' => 1])->assertRedirect();
    expect(DB::table('manual_bill_payments')->where('manual_bill_id', $billId)->count())->toBe(1)
        ->and(DB::table('transactions')->where('user_id', $owner->id)->count())->toBe(0);
    $this->actingAs($owner)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('manualBills.0.remaining', 2)
        ->where('manualBills.0.next_due', '2027-02-28'));
    $this->actingAs($owner)->put("/planning/manual-bills/{$billId}", $payload)->assertSessionHasErrors('manual_bill');
    $this->actingAs($other)->post("/planning/manual-bills/{$billId}/undo", ['cycle' => 1])->assertNotFound();
    $this->actingAs($owner)->post("/planning/manual-bills/{$billId}/undo", ['cycle' => 1])->assertRedirect();
    $this->actingAs($owner)->put("/planning/manual-bills/{$billId}", [...$payload, 'first_due_date' => '2027-01-01'])->assertRedirect();
    expect(app(ManualBillService::class)->forOwner($owner)[0]['next_due'])->toBe('2027-01-01');
    $this->actingAs($other)->get('/planning')->assertOk()->assertInertia(fn (Assert $page) => $page->has('manualBills', 0));
});

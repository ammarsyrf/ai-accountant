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

it('tracks monthly utilities and prepaid plans separately from installments', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $payload = ['request_key' => (string) Str::uuid(), 'name' => 'PLN', 'amount' => '200000', 'first_due_date' => '2027-01-31', 'installments' => 1, 'bill_type' => 'monthly'];
    $this->actingAs($owner)->post('/planning/manual-bills', $payload)->assertRedirect();
    $billId = DB::table('manual_bills')->where('user_id', $owner->id)->value('id');
    $this->actingAs($other)->post("/planning/manual-bills/{$billId}/amount", ['cycle' => 1, 'amount' => '225000'])->assertNotFound();
    $this->actingAs($owner)->post("/planning/manual-bills/{$billId}/amount", ['cycle' => 9999, 'amount' => '225000'])->assertUnprocessable();
    $this->actingAs($owner)->post("/planning/manual-bills/{$billId}/pay", ['cycle' => 9999])->assertUnprocessable();
    $this->actingAs($owner)->post("/planning/manual-bills/{$billId}/amount", ['cycle' => 1, 'amount' => '225000'])->assertRedirect();
    $this->actingAs($owner)->post("/planning/manual-bills/{$billId}/amount", ['cycle' => 1, 'amount' => '230000'])->assertRedirect();
    expect(DB::table('manual_bill_amounts')->where('manual_bill_id', $billId)->count())->toBe(1);
    $bill = app(ManualBillService::class)->forOwner($owner)[0];
    expect($bill['bill_type'])->toBe('monthly')->and($bill['remaining'])->toBeNull()
        ->and($bill['next_amount'])->toBe('230000.00')->and($bill['next_due'])->toBe('2027-01-31');
    $this->actingAs($owner)->post("/planning/manual-bills/{$billId}/pay", ['cycle' => 1])->assertRedirect();
    $bill = app(ManualBillService::class)->forOwner($owner)[0];
    expect($bill['next_due'])->toBe('2027-02-28')->and($bill['next_amount'])->toBeNull()
        ->and($bill['cycles'][0]['amount'])->toBe('230000.00');
    $this->actingAs($owner)->put("/planning/manual-bills/{$billId}", [...$payload, 'amount' => '250000'])->assertRedirect();
    $this->actingAs($owner)->post("/planning/manual-bills/{$billId}/active", ['is_active' => false])->assertRedirect();
    $this->actingAs($owner)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->has('manualBills', 0));
    $this->actingAs($other)->post("/planning/manual-bills/{$billId}/active", ['is_active' => true])->assertNotFound();
    $this->actingAs($owner)->post("/planning/manual-bills/{$billId}/active", ['is_active' => true])->assertRedirect();
    $this->actingAs($owner)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->where('manualBills.0.bill_type', 'monthly'));
    expect(DB::table('transactions')->where('user_id', $owner->id)->count())->toBe(0);
});

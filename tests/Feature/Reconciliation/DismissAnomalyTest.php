<?php

declare(strict_types=1);

use App\Domains\Reconciliation\Services\AnomalyDetectionService;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('dismisses only selected owner alerts without deleting transactions and allows new alerts', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $create = static fn (User $user, string $description) => Transaction::query()->create([
        'user_id' => $user->id, 'transaction_type' => TransactionType::Expense,
        'status' => TransactionStatus::Confirmed, 'transaction_date' => '2026-12-03',
        'description' => $description, 'amount' => '50000', 'currency_code' => 'IDR',
    ]);
    $create($owner, 'Duplicate');
    $create($owner, 'Duplicate');
    $create($owner, 'Other');
    $create($owner, 'Other');
    $detector = app(AnomalyDetectionService::class);
    $alerts = $detector->detectForOwner($owner);
    expect($alerts)->toHaveCount(2);
    $this->actingAs($other)->post('/reconciliation/anomalies/dismiss', ['keys' => [$alerts[0]['key']]])->assertRedirect();
    expect($other->fresh()->preferences['dismissed_anomalies'] ?? [])->toBe([]);
    $this->actingAs($owner)->post('/reconciliation/anomalies/dismiss', ['keys' => [$alerts[0]['key']]])->assertRedirect();
    $owner->refresh();
    expect($detector->detectForOwner($owner))->toHaveCount(1)
        ->and(Transaction::query()->forOwner($owner)->count())->toBe(4);
    $this->actingAs($owner)->get('/reconciliation')->assertOk()->assertInertia(fn (Assert $page) => $page->has('anomalies', 1));
    $remaining = $detector->detectForOwner($owner);
    $this->actingAs($owner)->post('/reconciliation/anomalies/dismiss', ['keys' => array_column($remaining, 'key')])->assertRedirect();
    expect($detector->detectForOwner($owner->fresh()))->toHaveCount(0);
    $create($owner, 'Duplicate');
    expect($detector->detectForOwner($owner->fresh()))->toHaveCount(1)
        ->and(Transaction::query()->forOwner($owner)->count())->toBe(5);
});

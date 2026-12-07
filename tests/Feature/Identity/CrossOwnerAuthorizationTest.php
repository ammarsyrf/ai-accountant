<?php

declare(strict_types=1);

use App\Domains\Identity\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('isolates audit logs by owner and blocks cross-owner IDOR access', function (): void {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    $logger = app(AuditLogger::class);
    $logA = $logger->record('auth.login', actor: $userA, auditable: $userA);
    $logB = $logger->record('auth.login', actor: $userB, auditable: $userB);

    $listResponse = $this->actingAs($userA)
        ->getJson("/api/v1/audit-logs?user_id={$userB->id}");

    $listResponse->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.id', $logA->id);

    $this->actingAs($userA)
        ->getJson("/api/v1/audit-logs/{$logA->id}")
        ->assertOk()
        ->assertJsonPath('data.audit_log.id', $logA->id);

    $this->actingAs($userA)
        ->getJson("/api/v1/audit-logs/{$logB->id}")
        ->assertStatus(403)
        ->assertExactJson([
            'success' => false,
            'message' => 'This action is unauthorized.',
            'errors' => [],
        ]);
});

it('enforces UserPolicy owner boundary and AuditLog immutability', function (): void {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    expect(Gate::forUser($userA)->allows('update', $userA))->toBeTrue()
        ->and(Gate::forUser($userA)->allows('update', $userB))->toBeFalse()
        ->and(Gate::forUser($userA)->allows('view', $userB))->toBeFalse();

    $log = app(AuditLogger::class)->record('auth.login', actor: $userA, auditable: $userA);

    expect(Gate::forUser($userA)->allows('update', $log))->toBeFalse()
        ->and(Gate::forUser($userA)->allows('delete', $log))->toBeFalse()
        ->and(fn () => $log->update(['action' => 'tampered']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});

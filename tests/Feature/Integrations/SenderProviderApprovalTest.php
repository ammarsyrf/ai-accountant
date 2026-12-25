<?php

declare(strict_types=1);

use App\Domains\Identity\Enums\UserRole;
use App\Domains\Identity\Models\AuditLog;
use App\Domains\Ingestion\Models\SenderRegistry;
use App\Models\User;

it('restricts sender provider trust and rejection strictly to admin/superadmin users with audit logs', function (): void {
    $regular = User::factory()->create(['role' => UserRole::User]);
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $discovered = SenderRegistry::query()->create([
        'slug' => 'new-local-bank',
        'name' => 'New Local Bank',
        'kind' => 'bank',
        'from_patterns' => ['newlocalbank.co.id'],
        'is_active' => true,
        'trust_status' => SenderRegistry::TRUST_DISCOVERED,
    ]);

    $suspicious = SenderRegistry::query()->create([
        'slug' => 'fake-bca',
        'name' => 'BCA Spoof',
        'kind' => 'bank',
        'from_patterns' => ['fake-bca.example'],
        'is_active' => false,
        'trust_status' => SenderRegistry::TRUST_SUSPICIOUS,
    ]);

    // Regular user cannot approve or reject global registry entries.
    $this->actingAs($regular)->post("/integrations/senders/{$discovered->id}/trust")->assertForbidden();
    $this->actingAs($regular)->post("/integrations/senders/{$suspicious->id}/reject")->assertForbidden();

    $this->actingAs($regular)->get('/integrations')->assertOk()->assertInertia(fn ($page) => $page
        ->where('canManageProviders', false)
        ->where('senderProviders', []));

    // Admin sees providers, approves discovered, rejects suspicious, and audit logs are recorded.
    $this->actingAs($admin)->get('/integrations')->assertOk()->assertInertia(fn ($page) => $page
        ->where('canManageProviders', true)
        ->has('senderProviders', 2));

    $this->actingAs($admin)->post("/integrations/senders/{$discovered->id}/trust")->assertRedirect();
    expect($discovered->fresh()->trust_status)->toBe(SenderRegistry::TRUST_TRUSTED)
        ->and($discovered->fresh()->trust_verified_by)->toBe($admin->id)
        ->and($discovered->fresh()->trust_verified_at)->not->toBeNull();

    $this->actingAs($admin)->post("/integrations/senders/{$suspicious->id}/reject")->assertRedirect();
    expect($suspicious->fresh()->trust_status)->toBe(SenderRegistry::TRUST_REJECTED)
        ->and($suspicious->fresh()->is_active)->toBeFalse();

    // Rejected sender cannot be reactivated via HTTP either.
    $this->actingAs($admin)->post("/integrations/senders/{$suspicious->id}/trust")->assertSessionHasErrors('integration');
    expect($suspicious->fresh()->trust_status)->toBe(SenderRegistry::TRUST_REJECTED);

    expect(AuditLog::query()->where('action', 'sender_registry.trusted')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'sender_registry.rejected')->exists())->toBeTrue();
});

<?php

declare(strict_types=1);

use App\Domains\Identity\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('updates owner profile and writes sanitized old/new values to audit_logs', function (): void {
    $owner = User::factory()->create([
        'name' => 'Initial Owner',
        'email' => 'initial@domain.com',
        'timezone' => 'Asia/Jakarta',
    ]);

    $this->actingAs($owner)
        ->get('/settings/profile')
        ->assertOk();

    $this->actingAs($owner)
        ->patch('/settings/profile', [
            'name' => 'Updated Owner',
            'email' => 'updated@domain.com',
            'timezone' => 'Asia/Makassar',
        ])
        ->assertRedirect();

    $owner->refresh();

    expect($owner->name)->toBe('Updated Owner')
        ->and($owner->email)->toBe('updated@domain.com')
        ->and($owner->timezone)->toBe('Asia/Makassar');

    $audit = AuditLog::query()
        ->where('user_id', $owner->id)
        ->where('action', 'profile.updated')
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit->old_values['name'])->toBe('Initial Owner')
        ->and($audit->new_values['name'])->toBe('Updated Owner')
        ->and($audit->new_values['timezone'])->toBe('Asia/Makassar');
});

it('updates owner password with current_password validation and never logs password values', function (): void {
    $owner = User::factory()->create([
        'password' => 'OldPassword123',
    ]);

    $this->actingAs($owner)
        ->put('/settings/password', [
            'current_password' => 'WrongPassword123',
            'password' => 'NewPassword456',
            'password_confirmation' => 'NewPassword456',
        ])
        ->assertSessionHasErrors('current_password');

    $this->actingAs($owner)
        ->put('/settings/password', [
            'current_password' => 'OldPassword123',
            'password' => 'NewPassword456',
            'password_confirmation' => 'NewPassword456',
        ])
        ->assertRedirect();

    expect(Hash::check('NewPassword456', $owner->fresh()->password))->toBeTrue();

    $audit = AuditLog::query()
        ->where('user_id', $owner->id)
        ->where('action', 'password.updated')
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit->old_values)->toBeNull()
        ->and($audit->new_values)->toBeNull();
});

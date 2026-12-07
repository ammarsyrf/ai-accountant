<?php

declare(strict_types=1);

use App\Domains\Identity\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

it('allows single-owner registration when no user exists and closes registration afterward', function (): void {
    $this->get('/register')->assertOk();

    $response = $this->post('/register', [
        'name' => 'Owner One',
        'email' => 'owner@domain.com',
        'password' => 'StrongPass123',
        'password_confirmation' => 'StrongPass123',
    ]);

    $response->assertRedirect('/');
    $this->assertAuthenticated();

    expect(User::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'owner.registered')->count())->toBe(1);

    $this->post('/logout')->assertRedirect('/login');
    $this->assertGuest();

    $this->get('/register')->assertRedirect('/login');

    $this->post('/register', [
        'name' => 'Intruder',
        'email' => 'intruder@domain.com',
        'password' => 'StrongPass123',
        'password_confirmation' => 'StrongPass123',
    ])->assertForbidden();

    expect(User::query()->count())->toBe(1);
});

it('authenticates owner, regenerates session, logs audit trail, and rate limits failed logins', function (): void {
    $owner = User::factory()->create([
        'email' => 'owner@domain.com',
        'password' => 'StrongPass123',
    ]);

    RateLimiter::clear('owner@domain.com|127.0.0.1');

    for ($i = 0; $i < 5; $i++) {
        $this->post('/login', [
            'email' => 'owner@domain.com',
            'password' => 'WrongPass999',
        ])->assertSessionHasErrors('email');
    }

    $failedLogs = AuditLog::query()->where('action', 'auth.login_failed')->get();
    expect($failedLogs)->toHaveCount(5)
        ->and(json_encode($failedLogs->first()->new_values))->not->toContain('WrongPass999');

    $this->postJson('/login', [
        'email' => 'owner@domain.com',
        'password' => 'WrongPass999',
    ])->assertStatus(429)
        ->assertJsonPath('success', false);

    RateLimiter::clear('owner@domain.com|127.0.0.1');

    $this->post('/login', [
        'email' => 'owner@domain.com',
        'password' => 'StrongPass123',
    ])->assertRedirect('/');

    $this->assertAuthenticatedAs($owner);
    expect($owner->fresh()->last_login_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'auth.login')->where('user_id', $owner->id)->count())->toBe(1);
});

it('protects /api/v1/auth/user and /api/v1/auth/logout with standard JSON envelopes', function (): void {
    $this->getJson('/api/v1/auth/user')
        ->assertStatus(401)
        ->assertExactJson([
            'success' => false,
            'message' => 'Unauthenticated.',
            'errors' => [],
        ]);

    $owner = User::factory()->create([
        'email' => 'owner@domain.com',
    ]);

    $userResponse = $this->actingAs($owner)->getJson('/api/v1/auth/user');

    $userResponse->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.user.email', 'owner@domain.com');

    expect($userResponse->json('data.user'))->not->toHaveKeys(['password', 'remember_token']);

    $this->actingAs($owner)
        ->postJson('/api/v1/auth/logout')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.logged_out', true);

    expect(AuditLog::query()->where('action', 'auth.logout')->where('user_id', $owner->id)->count())->toBe(1);
});

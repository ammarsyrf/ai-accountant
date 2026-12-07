<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('renders the M0 foundation Inertia status page', function (): void {
    $response = $this->get('/');

    $response->assertOk()
        ->assertHeader('X-Correlation-Id')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Foundation/Status')
            ->where('milestone', 'M0 Foundation')
            ->where('baseCurrency', 'IDR')
            ->where('storageTimezone', 'UTC')
            ->where('displayTimezone', 'Asia/Jakarta')
        );
});

it('returns the standard JSON envelope and correlation id from /api/v1/health', function (): void {
    $response = $this->getJson('/api/v1/health', [
        'X-Correlation-Id' => 'm0-smoke-test-001',
    ]);

    $response->assertOk()
        ->assertHeader('X-Correlation-Id', 'm0-smoke-test-001')
        ->assertExactJson([
            'success' => true,
            'data' => [
                'status' => 'ok',
                'milestone' => 'M0',
                'currency' => 'IDR',
                'timezone' => 'UTC',
            ],
            'meta' => [],
        ]);
});

it('enforces MySQL strict mode, UTC session timezone, and private documents storage', function (): void {
    $row = DB::selectOne('SELECT @@sql_mode AS sql_mode, @@session.time_zone AS tz');

    expect($row->sql_mode)->toContain('STRICT_TRANS_TABLES')
        ->and($row->tz)->toBe('+00:00')
        ->and(config('filesystems.disks.documents.serve'))->toBeFalse()
        ->and(config('filesystems.disks.documents.root'))->toContain('private');
});

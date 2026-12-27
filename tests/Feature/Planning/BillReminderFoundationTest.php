<?php

declare(strict_types=1);

use App\Console\Commands\SyncRecurringBillsCommand;
use App\Domains\Planning\Notifications\BillReminderNotification;
use App\Domains\Planning\Services\BillReminderDeliveryService;
use App\Domains\Planning\Services\RecurringBillService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

it('records scheduler metadata, guards against duplicate daily runs, and respects Jakarta midnight rollover', function (): void {
    Cache::forget(SyncRecurringBillsCommand::LAST_DATE_CACHE_KEY);
    Cache::forget(SyncRecurringBillsCommand::LAST_RUN_CACHE_KEY);

    User::factory()->create();

    $this->travelTo(CarbonImmutable::parse('2026-12-28 04:08:00', 'Asia/Jakarta'));
    $this->artisan('accountant:sync-recurring-bills')->assertSuccessful();

    $summary = Cache::get(SyncRecurringBillsCommand::LAST_RUN_CACHE_KEY);
    expect($summary)->toBeArray()
        ->and($summary['status'])->toBe('completed')
        ->and($summary['date_jakarta'])->toBe('2026-12-28')
        ->and($summary['users_processed'])->toBe(1)
        ->and($summary['skipped_locked'])->toBe(0)
        ->and($summary['failed_users'])->toBe(0)
        ->and($summary['forced'])->toBeFalse()
        ->and(Cache::get(SyncRecurringBillsCommand::LAST_DATE_CACHE_KEY))->toBe('2026-12-28');

    // Second run same Jakarta day skips cleanly without --force.
    $this->artisan('accountant:sync-recurring-bills')->assertSuccessful();
    expect(Cache::get(SyncRecurringBillsCommand::LAST_RUN_CACHE_KEY)['ran_at'])->toBe($summary['ran_at']);

    // --force runs again explicitly.
    $this->artisan('accountant:sync-recurring-bills --force')->assertSuccessful();
    expect(Cache::get(SyncRecurringBillsCommand::LAST_RUN_CACHE_KEY)['forced'])->toBeTrue();

    // Midnight Jakarta rollover allows next day's automatic run.
    $this->travelTo(CarbonImmutable::parse('2026-12-29 00:05:00', 'Asia/Jakarta'));
    $this->artisan('accountant:sync-recurring-bills')->assertSuccessful();
    expect(Cache::get(SyncRecurringBillsCommand::LAST_DATE_CACHE_KEY))->toBe('2026-12-29')
        ->and(Cache::get(SyncRecurringBillsCommand::LAST_RUN_CACHE_KEY)['forced'])->toBeFalse();
});

it('marks scheduler run as partial without setting daily guard when an owner is locked', function (): void {
    Cache::forget(SyncRecurringBillsCommand::LAST_DATE_CACHE_KEY);
    Cache::forget(SyncRecurringBillsCommand::LAST_RUN_CACHE_KEY);

    User::factory()->create();
    $locked = User::factory()->create();

    $lock = Cache::lock('recurring-bills-owner-'.$locked->id, 60);
    expect($lock->get())->toBeTrue();

    try {
        $this->artisan('accountant:sync-recurring-bills')->assertSuccessful();
    } finally {
        $lock->release();
    }

    $summary = Cache::get(SyncRecurringBillsCommand::LAST_RUN_CACHE_KEY);
    expect($summary['status'])->toBe('partial')
        ->and($summary['users_processed'])->toBe(1)
        ->and($summary['skipped_locked'])->toBe(1)
        ->and(Cache::get(SyncRecurringBillsCommand::LAST_DATE_CACHE_KEY))->toBeNull();
});

it('skips concurrent scheduler execution without overwriting last run metadata', function (): void {
    Cache::forever(SyncRecurringBillsCommand::LAST_RUN_CACHE_KEY, ['status' => 'completed', 'marker' => 'keep']);
    $lock = Cache::lock(SyncRecurringBillsCommand::RUNNING_LOCK_KEY, 60);
    expect($lock->get())->toBeTrue();

    try {
        $this->artisan('accountant:sync-recurring-bills')->assertSuccessful();
    } finally {
        $lock->release();
    }

    expect(Cache::get(SyncRecurringBillsCommand::LAST_RUN_CACHE_KEY)['marker'] ?? null)->toBe('keep');
});

it('reports channel configuration accurately and blocks unconfigured external opt-in', function (): void {
    config([
        'mail.default' => 'log',
        'mail.from.address' => 'hello@example.com',
    ]);

    $delivery = app(BillReminderDeliveryService::class);
    $status = $delivery->channelStatus();

    expect($status['in_app']['active'])->toBeTrue()
        ->and($status['email']['configured'])->toBeFalse()
        ->and($status['push']['configured'])->toBeFalse();

    $owner = User::factory()->create();
    $this->actingAs($owner)->post('/planning/bills/preferences', [
        'enabled' => true,
        'days' => 7,
        'channels' => ['in_app' => true, 'email' => true, 'push' => true],
    ])->assertRedirect();

    $prefs = app(RecurringBillService::class)->reminderPreferences($owner->fresh());
    expect($prefs['channels']['in_app'])->toBeTrue()
        ->and($prefs['channels']['email'])->toBeFalse()
        ->and($prefs['channels']['push'])->toBeFalse();
});

it('tracks queued -> sent -> failed delivery lifecycle, prevents duplicates, and blocks stale jobs', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 08:00:00', 'Asia/Jakarta'));
    Notification::fake();

    config([
        'mail.default' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.example.net',
        'mail.mailers.smtp.username' => 'mailer',
        'mail.from.address' => 'noreply@example.net',
    ]);

    $owner = User::factory()->create([
        'preferences' => [
            'base_currency' => 'USD',
            'bill_reminders_enabled' => true,
            'bill_reminder_days' => 14,
            'bill_reminder_channels' => ['in_app' => true, 'email' => true, 'push' => false],
        ],
    ]);
    $nonOptedIn = User::factory()->create();

    $patternId = DB::table('recurring_bills')->insertGetId([
        'user_id' => $owner->id,
        'merchant_name' => 'Kopi Rutin',
        'average_amount' => '123456.00',
        'currency' => 'IDR',
        'interval_days' => 30,
        'next_due_date' => '2026-12-30',
        'status' => 'suggested',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $activeId = DB::table('recurring_bills')->insertGetId([
        'user_id' => $owner->id,
        'merchant_name' => 'Internet Rumah',
        'average_amount' => '350000.00',
        'currency' => 'IDR',
        'interval_days' => 30,
        'next_due_date' => '2026-12-31',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Paid bill and other user's bill must never be notified.
    DB::table('recurring_bills')->insert([
        [
            'user_id' => $owner->id,
            'merchant_name' => 'Sudah Lunas',
            'average_amount' => '99999.00',
            'currency' => 'IDR',
            'interval_days' => 30,
            'next_due_date' => '2026-12-30',
            'status' => 'paid',
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'user_id' => $nonOptedIn->id,
            'merchant_name' => 'Tagihan Orang Lain',
            'average_amount' => '50000.00',
            'currency' => 'IDR',
            'interval_days' => 30,
            'next_due_date' => '2026-12-30',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $delivery = app(BillReminderDeliveryService::class);

    // Dry run queues nothing and writes nothing.
    $dry = $delivery->dispatchForOwner($owner->fresh(), true);
    expect($dry['would_send'])->toBe(2)->and($dry['queued'])->toBe(0);
    Notification::assertNothingSent();

    // First dispatch marks cycles as 'queued' (NOT 'sent') and preserves unrelated preferences.
    $first = $delivery->dispatchForOwner($owner->fresh());
    expect($first['queued'])->toBe(2)->and($first['skipped_duplicate'])->toBe(0);
    Notification::assertSentToTimes($owner, BillReminderNotification::class, 2);
    Notification::assertNotSentTo($nonOptedIn, BillReminderNotification::class);

    $freshOwner = $owner->fresh();
    expect($freshOwner->preferences['base_currency'])->toBe('USD')
        ->and($delivery->deliveryState($freshOwner, "email:{$patternId}:2026-12-30")['status'])->toBe('queued')
        ->and($delivery->deliveryState($freshOwner, "email:{$activeId}:2026-12-31")['status'])->toBe('queued');

    // Immediate re-dispatch skips already-queued cycles.
    $second = $delivery->dispatchForOwner($freshOwner);
    expect($second['queued'])->toBe(0)->and($second['skipped_queued'])->toBe(2);

    // Privacy-minimal copy check.
    Notification::assertSentTo($owner, BillReminderNotification::class, function (BillReminderNotification $n) use ($owner): bool {
        $mail = $n->toMail($owner);
        $joined = implode(' ', $mail->introLines);
        if ($n->billName === 'Kopi Rutin') {
            return str_contains($mail->subject, 'Perkiraan') && ! str_contains($joined, '123456') && ! str_contains($joined, '123.456');
        }

        return str_contains($mail->subject, 'Pengingat') && str_contains($joined, 'aktif') && ! str_contains($joined, '350000');
    });

    // Actual NotificationSent event transitions pattern cycle to 'sent'.
    $patternNotification = new BillReminderNotification('Kopi Rutin', '2026-12-30', 'pattern_estimate', 'upcoming_estimate', $patternId, "email:{$patternId}:2026-12-30", $owner->id);
    event(new NotificationSent($freshOwner, $patternNotification, 'mail'));
    expect($delivery->deliveryState($owner->fresh(), "email:{$patternId}:2026-12-30")['status'])->toBe('sent');

    // Stale queued job check: already-sent cycle returns empty via().
    expect($patternNotification->via($owner->fresh()))->toBe([]);

    // Failed notification transitions active cycle to 'failed' so retry is allowed.
    $activeNotification = new BillReminderNotification('Internet Rumah', '2026-12-31', 'confirmed_bill', 'upcoming_estimate', $activeId, "email:{$activeId}:2026-12-31", $owner->id);
    $activeNotification->failed(new RuntimeException('SMTP timeout'));
    expect($delivery->deliveryState($owner->fresh(), "email:{$activeId}:2026-12-31")['status'])->toBe('failed');

    // Retry queues only the failed cycle; already-sent pattern cycle is skipped.
    $retry = $delivery->dispatchForOwner($owner->fresh());
    expect($retry['queued'])->toBe(1)->and($retry['skipped_duplicate'])->toBe(1);

    // Stale queued job check: marking bill paid cancels delivery via().
    DB::table('recurring_bills')->where('id', $activeId)->update(['status' => 'paid']);
    expect($activeNotification->via($owner->fresh()))->toBe([]);

    // Legacy serialized job without billId/dedupKey still works cleanly.
    $legacy = new BillReminderNotification('Legacy Bill', '2026-12-31', 'pattern_estimate', 'upcoming_estimate');
    expect($legacy->via($owner->fresh()))->toBe(['mail']);

    // markCancelled must NEVER overwrite an already 'sent' record.
    $delivery->markCancelled($owner->fresh(), "email:{$patternId}:2026-12-30");
    expect($delivery->deliveryState($owner->fresh(), "email:{$patternId}:2026-12-30")['status'])->toBe('sent');

    // Cancelled queued cycle transitions to 'cancelled' (not stuck in 'queued') and can re-queue if reopened.
    $reopenId = DB::table('recurring_bills')->insertGetId([
        'user_id' => $owner->id,
        'merchant_name' => 'Langganan Musik',
        'average_amount' => '55000.00',
        'currency' => 'IDR',
        'interval_days' => 30,
        'next_due_date' => '2027-01-01',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $reopenKey = "email:{$reopenId}:2027-01-01";
    $queuedRes = $delivery->dispatchForOwner($owner->fresh());
    expect($queuedRes['queued'])->toBe(1)
        ->and($delivery->deliveryState($owner->fresh(), $reopenKey)['status'])->toBe('queued');

    // Simulate user marking bill paid before queue worker executes via().
    DB::table('recurring_bills')->where('id', $reopenId)->update(['status' => 'paid']);
    $reopenNotification = new BillReminderNotification('Langganan Musik', '2027-01-01', 'confirmed_bill', 'upcoming_estimate', $reopenId, $reopenKey, $owner->id);
    expect($reopenNotification->via($owner->fresh()))->toBe([])
        ->and($delivery->deliveryState($owner->fresh(), $reopenKey)['status'])->toBe('cancelled');

    // Reopening the bill allows immediate re-queue without hitting skipped_queued.
    DB::table('recurring_bills')->where('id', $reopenId)->update(['status' => 'active']);
    $requeued = $delivery->dispatchForOwner($owner->fresh());
    expect($requeued['queued'])->toBe(1)->and($requeued['skipped_queued'])->toBe(0);

    // Changing base_currency atomically preserves bill reminder preferences and delivery state.
    $this->actingAs($owner->fresh())->post('/settings/currency', ['base_currency' => 'SGD'])->assertRedirect();
    $afterCurrency = $owner->fresh();
    expect($afterCurrency->preferences['base_currency'])->toBe('SGD')
        ->and($afterCurrency->preferences['bill_reminder_channels']['email'])->toBeTrue()
        ->and($delivery->deliveryState($afterCurrency, $reopenKey)['status'])->toBe('queued');
});

it('command returns success without sending when mail driver is log', function (): void {
    Notification::fake();
    config(['mail.default' => 'log']);

    $this->artisan('accountant:dispatch-bill-reminders --dry-run')->assertSuccessful();
    Notification::assertNothingSent();
});

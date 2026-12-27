<?php

declare(strict_types=1);

use App\Console\Commands\SyncRecurringBillsCommand;
use App\Domains\Planning\Notifications\BillReminderNotification;
use App\Domains\Planning\Services\BillReminderDeliveryService;
use App\Domains\Planning\Services\RecurringBillService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

it('records scheduler metadata, guards against duplicate daily runs, and skips locked owners', function (): void {
    $todayJakarta = now('Asia/Jakarta')->toDateString();
    Cache::forget(SyncRecurringBillsCommand::LAST_DATE_CACHE_KEY);
    Cache::forget(SyncRecurringBillsCommand::LAST_RUN_CACHE_KEY);

    $owner = User::factory()->create();
    $locked = User::factory()->create();

    $lock = Cache::lock('recurring-bills-owner-'.$locked->id, 60);
    expect($lock->get())->toBeTrue();

    try {
        $this->artisan('accountant:sync-recurring-bills')->assertSuccessful();
    } finally {
        $lock->release();
    }

    $summary = Cache::get(SyncRecurringBillsCommand::LAST_RUN_CACHE_KEY);
    expect($summary)->toBeArray()
        ->and($summary['status'])->toBe('completed')
        ->and($summary['date_jakarta'])->toBe($todayJakarta)
        ->and($summary['users_processed'])->toBe(1)
        ->and($summary['skipped_locked'])->toBe(1)
        ->and($summary['forced'])->toBeFalse();

    // Second run same Jakarta day skips cleanly without --force.
    $this->artisan('accountant:sync-recurring-bills')->assertSuccessful();
    expect(Cache::get(SyncRecurringBillsCommand::LAST_RUN_CACHE_KEY)['ran_at'])->toBe($summary['ran_at']);

    // --force runs again explicitly.
    $this->artisan('accountant:sync-recurring-bills --force')->assertSuccessful();
    expect(Cache::get(SyncRecurringBillsCommand::LAST_RUN_CACHE_KEY)['forced'])->toBeTrue();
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

it('dispatches privacy-minimal email reminders once per cycle with dry-run and failure safety', function (): void {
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

    DB::table('recurring_bills')->insert([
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

    // Dry run sends nothing and records nothing.
    $dry = $delivery->dispatchForOwner($owner->fresh(), true);
    expect($dry['would_send'])->toBe(2)->and($dry['sent'])->toBe(0);
    Notification::assertNothingSent();

    // Real dispatch sends once per bill/cycle.
    $first = $delivery->dispatchForOwner($owner->fresh());
    expect($first['sent'])->toBe(2)->and($first['skipped_duplicate'])->toBe(0);
    Notification::assertSentToTimes($owner, BillReminderNotification::class, 2);
    Notification::assertNotSentTo($nonOptedIn, BillReminderNotification::class);

    // Verify privacy-minimal copy distinguishes pattern estimate vs confirmed bill and hides amounts.
    Notification::assertSentTo($owner, BillReminderNotification::class, function (BillReminderNotification $n) use ($owner): bool {
        $mail = $n->toMail($owner);
        $joined = implode(' ', $mail->introLines);
        if ($n->billName === 'Kopi Rutin') {
            return str_contains($mail->subject, 'Perkiraan') && ! str_contains($joined, '123456') && ! str_contains($joined, '123.456');
        }

        return str_contains($mail->subject, 'Pengingat') && str_contains($joined, 'aktif') && ! str_contains($joined, '350000');
    });

    // Second run same cycle skips duplicates.
    $second = $delivery->dispatchForOwner($owner->fresh());
    expect($second['sent'])->toBe(0)->and($second['skipped_duplicate'])->toBe(2);

    // Advancing due date to next cycle triggers a fresh reminder.
    DB::table('recurring_bills')->where('id', $patternId)->update(['next_due_date' => '2027-01-02']);
    $third = $delivery->dispatchForOwner($owner->fresh());
    expect($third['sent'])->toBe(1)->and($third['skipped_duplicate'])->toBe(1);
});

it('command returns success without sending when mail driver is log', function (): void {
    Notification::fake();
    config(['mail.default' => 'log']);

    $this->artisan('accountant:dispatch-bill-reminders --dry-run')->assertSuccessful();
    Notification::assertNothingSent();
});

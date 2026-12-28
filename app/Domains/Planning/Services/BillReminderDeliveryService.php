<?php

declare(strict_types=1);

namespace App\Domains\Planning\Services;

use App\Domains\Planning\Notifications\BillReminderNotification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Manages opt-in external bill reminder dispatch and delivery state transitions.
 *
 * Delivery guarantee: best-effort deduplicated (at-least-once), not mathematical
 * exactly-once, because SMTP has no distributed two-phase commit with MySQL.
 */
final class BillReminderDeliveryService
{
    public const QUEUED_STALE_MINUTES = 60;

    public const RETENTION_DAYS = 90;

    public function __construct(
        private readonly RecurringBillService $bills,
    ) {}

    /**
     * Inspect actual configured delivery channels without leaking secrets.
     *
     * @return array{
     *     in_app: array{configured: bool, active: bool, reason: ?string},
     *     email: array{configured: bool, active: bool, reason: ?string},
     *     push: array{configured: bool, active: bool, reason: ?string}
     * }
     */
    public function channelStatus(): array
    {
        $defaultMailer = (string) config('mail.default', 'log');
        $fromAddress = (string) config('mail.from.address', '');
        $fromValid = $fromAddress !== '' && $fromAddress !== 'hello@example.com';

        $emailConfigured = false;
        if (! in_array($defaultMailer, ['log', 'array', ''], true) && $fromValid) {
            if ($defaultMailer === 'smtp') {
                $host = (string) config('mail.mailers.smtp.host', '');
                $username = (string) config('mail.mailers.smtp.username', '');
                $emailConfigured = $host !== '' && $host !== '127.0.0.1' && $username !== '';
            } else {
                $emailConfigured = true;
            }
        }

        return [
            'in_app' => [
                'configured' => true,
                'active' => true,
                'reason' => null,
            ],
            'email' => [
                'configured' => $emailConfigured,
                'active' => $emailConfigured,
                'reason' => $emailConfigured
                    ? null
                    : "Pengiriman email belum aktif (mail.default={$defaultMailer}, SMTP produksi belum dikonfigurasi).",
            ],
            'push' => [
                'configured' => false,
                'active' => false,
                'reason' => 'Provider Web Push (VAPID/service worker) belum dikonfigurasi.',
            ],
        ];
    }

    /**
     * Enqueue opt-in email reminders for a single owner with per-cycle deduplication.
     * Marks cycles as 'queued' (never 'sent') until NotificationSent fires.
     *
     * @return array{queued: int, would_send: int, skipped_unconfigured: int, skipped_duplicate: int, skipped_queued: int, failed: int}
     */
    public function dispatchForOwner(User $owner, bool $dryRun = false): array
    {
        $result = [
            'queued' => 0,
            'would_send' => 0,
            'skipped_unconfigured' => 0,
            'skipped_duplicate' => 0,
            'skipped_queued' => 0,
            'failed' => 0,
        ];

        $prefs = $this->bills->reminderPreferences($owner);
        if (! $prefs['enabled'] || ! $prefs['channels']['email']) {
            return $result;
        }

        if (! $this->channelStatus()['email']['configured']) {
            $result['skipped_unconfigured'] = 1;

            return $result;
        }

        return Cache::lock('bill-reminder-dispatch-'.$owner->id, 120)->block(5, function () use ($owner, $dryRun, &$result): array {
            $fresh = User::query()->find($owner->id);
            if ($fresh === null) {
                return $result;
            }

            $freshPrefs = $this->bills->reminderPreferences($fresh);
            if (! $freshPrefs['enabled'] || ! $freshPrefs['channels']['email']) {
                return $result;
            }

            $reminders = $this->bills->remindersForOwner($fresh, 10);
            $now = now('Asia/Jakarta');

            foreach ($reminders as $reminder) {
                $dedupKey = "email:{$reminder['id']}:{$reminder['date']}";
                $state = $this->deliveryState($fresh, $dedupKey);

                if ($state['status'] === 'sent') {
                    $result['skipped_duplicate']++;

                    continue;
                }

                if ($state['status'] === 'queued' && $state['queued_at'] !== null) {
                    try {
                        $queuedAt = CarbonImmutable::parse($state['queued_at']);
                        if ($queuedAt->greaterThan($now->subMinutes(self::QUEUED_STALE_MINUTES))) {
                            $result['skipped_queued']++;

                            continue;
                        }
                    } catch (\Throwable) {
                        // Treat unparseable queued_at as stale and allow retry.
                    }
                }

                if ($dryRun) {
                    $result['would_send']++;

                    continue;
                }

                $this->markQueued($fresh, $dedupKey);

                try {
                    $fresh->notify(new BillReminderNotification(
                        billName: $reminder['name'],
                        dueDate: $reminder['date'],
                        origin: $reminder['origin'],
                        urgency: $reminder['status'],
                        billId: $reminder['id'],
                        dedupKey: $dedupKey,
                        userId: $fresh->id,
                    ));

                    $result['queued']++;
                } catch (\Throwable $e) {
                    $this->markFailed($fresh, $dedupKey, class_basename($e));
                    Log::warning('bill_reminder.dispatch.failed', [
                        'user_id' => $fresh->id,
                        'bill_id' => $reminder['id'],
                        'channel' => 'email',
                        'error' => class_basename($e),
                    ]);
                    $result['failed']++;
                }
            }

            return $result;
        });
    }

    /**
     * Re-check live DB state immediately before actual notification delivery.
     */
    public function shouldDeliver(User $notifiable, int $billId, string $dueDate, string $dedupKey): bool
    {
        if (! $this->channelStatus()['email']['configured']) {
            return false;
        }

        $fresh = User::query()->find($notifiable->id);
        if ($fresh === null) {
            return false;
        }

        $prefs = $this->bills->reminderPreferences($fresh);
        if (! $prefs['enabled'] || ! $prefs['channels']['email']) {
            return false;
        }

        $bill = DB::table('recurring_bills')->where('id', $billId)->first();
        if ($bill === null || (int) $bill->user_id !== $fresh->id) {
            return false;
        }

        if (! in_array($bill->status, ['suggested', 'active', 'unpaid', 'overdue'], true) || (string) $bill->next_due_date !== $dueDate) {
            return false;
        }

        $dismissed = is_array($fresh->preferences['bill_reminder_dismissed'] ?? null)
            ? $fresh->preferences['bill_reminder_dismissed']
            : [];
        if (array_key_exists($billId.':'.$dueDate, $dismissed)) {
            return false;
        }

        if ($this->deliveryState($fresh, $dedupKey)['status'] === 'sent') {
            return false;
        }

        return true;
    }

    public function markQueued(User $owner, string $dedupKey): void
    {
        $now = now('Asia/Jakarta')->toIso8601String();
        $this->updateDeliveryRecord($owner, $dedupKey, [
            'status' => 'queued',
            'queued_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function markSent(User $owner, string $dedupKey): void
    {
        $now = now('Asia/Jakarta')->toIso8601String();
        $this->updateDeliveryRecord($owner, $dedupKey, [
            'status' => 'sent',
            'sent_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function markFailed(User $owner, string $dedupKey, string $errorClass): void
    {
        $now = now('Asia/Jakarta')->toIso8601String();
        $this->updateDeliveryRecord($owner, $dedupKey, [
            'status' => 'failed',
            'failed_at' => $now,
            'updated_at' => $now,
            'error' => mb_substr($errorClass, 0, 80),
        ]);
    }

    /**
     * Transition a queued cycle to 'cancelled' without overwriting an already 'sent' record.
     */
    public function markCancelled(User $owner, string $dedupKey): void
    {
        $owner->updatePreferencesAtomically(static function (array $prefs) use ($dedupKey): array {
            $deliveries = is_array($prefs['bill_reminder_deliveries'] ?? null)
                ? $prefs['bill_reminder_deliveries']
                : [];
            $existing = $deliveries[$dedupKey] ?? null;

            if (! is_array($existing) || ($existing['status'] ?? null) !== 'queued') {
                return $prefs;
            }

            $now = now('Asia/Jakarta')->toIso8601String();
            $deliveries[$dedupKey] = [
                'status' => 'cancelled',
                'cancelled_at' => $now,
                'updated_at' => $now,
            ];
            $prefs['bill_reminder_deliveries'] = $deliveries;

            return $prefs;
        });
    }

    /**
     * @return array{status: string, queued_at: ?string}
     */
    public function deliveryState(User $owner, string $dedupKey): array
    {
        $prefs = is_array($owner->preferences) ? $owner->preferences : [];
        $deliveries = is_array($prefs['bill_reminder_deliveries'] ?? null)
            ? $prefs['bill_reminder_deliveries']
            : [];

        if (isset($deliveries[$dedupKey]) && is_array($deliveries[$dedupKey])) {
            return [
                'status' => (string) ($deliveries[$dedupKey]['status'] ?? 'unknown'),
                'queued_at' => isset($deliveries[$dedupKey]['queued_at']) ? (string) $deliveries[$dedupKey]['queued_at'] : null,
            ];
        }

        // Backward compatibility with legacy bill_reminder_sent timestamps.
        $legacy = is_array($prefs['bill_reminder_sent'] ?? null) ? $prefs['bill_reminder_sent'] : [];
        if (array_key_exists($dedupKey, $legacy)) {
            return ['status' => 'sent', 'queued_at' => null];
        }

        return ['status' => 'none', 'queued_at' => null];
    }

    /**
     * @param  array<string, string>  $record
     */
    private function updateDeliveryRecord(User $owner, string $dedupKey, array $record): void
    {
        $owner->updatePreferencesAtomically(static function (array $prefs) use ($dedupKey, $record): array {
            $deliveries = is_array($prefs['bill_reminder_deliveries'] ?? null)
                ? $prefs['bill_reminder_deliveries']
                : [];

            $cutoff = now('Asia/Jakarta')->subDays(self::RETENTION_DAYS);
            $pruned = [];
            foreach ($deliveries as $key => $entry) {
                if (! is_string($key) || ! is_array($entry)) {
                    continue;
                }
                $ts = (string) ($entry['updated_at'] ?? $entry['sent_at'] ?? $entry['queued_at'] ?? $entry['failed_at'] ?? '');
                if ($ts === '') {
                    continue;
                }
                try {
                    if (CarbonImmutable::parse($ts)->greaterThanOrEqualTo($cutoff)) {
                        $pruned[$key] = $entry;
                    }
                } catch (\Throwable) {
                    // Drop unparseable timestamps.
                }
            }

            $pruned[$dedupKey] = $record;
            $prefs['bill_reminder_deliveries'] = $pruned;

            return $prefs;
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\Planning\Services;

use App\Domains\Planning\Notifications\BillReminderNotification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

final class BillReminderDeliveryService
{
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
     * Dispatch opt-in email reminders for a single owner with per-cycle deduplication.
     *
     * @return array{sent: int, would_send: int, skipped_unconfigured: int, skipped_duplicate: int, failed: int}
     */
    public function dispatchForOwner(User $owner, bool $dryRun = false): array
    {
        $result = [
            'sent' => 0,
            'would_send' => 0,
            'skipped_unconfigured' => 0,
            'skipped_duplicate' => 0,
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
            $reminders = $this->bills->remindersForOwner($owner, 10);
            $userPrefs = is_array($owner->preferences) ? $owner->preferences : [];
            $sentLog = is_array($userPrefs['bill_reminder_sent'] ?? null)
                ? $userPrefs['bill_reminder_sent']
                : [];

            $cutoff = now('Asia/Jakarta')->subDays(90);
            $pruned = [];
            foreach ($sentLog as $key => $timestamp) {
                if (! is_string($key) || ! is_string($timestamp)) {
                    continue;
                }
                try {
                    if (CarbonImmutable::parse($timestamp)->greaterThanOrEqualTo($cutoff)) {
                        $pruned[$key] = $timestamp;
                    }
                } catch (\Throwable) {
                    // Drop unparseable timestamps.
                }
            }

            $dirty = false;

            foreach ($reminders as $reminder) {
                $dedupKey = "email:{$reminder['id']}:{$reminder['date']}";
                if (array_key_exists($dedupKey, $pruned)) {
                    $result['skipped_duplicate']++;

                    continue;
                }

                if ($dryRun) {
                    $result['would_send']++;

                    continue;
                }

                try {
                    $owner->notify(new BillReminderNotification(
                        billName: $reminder['name'],
                        dueDate: $reminder['date'],
                        origin: $reminder['origin'],
                        urgency: $reminder['status'],
                    ));

                    $pruned[$dedupKey] = now('Asia/Jakarta')->toIso8601String();
                    $dirty = true;
                    $result['sent']++;
                } catch (\Throwable $e) {
                    Log::warning('bill_reminder.dispatch.failed', [
                        'user_id' => $owner->id,
                        'bill_id' => $reminder['id'],
                        'channel' => 'email',
                        'error' => class_basename($e),
                    ]);
                    $result['failed']++;
                }
            }

            if ($dirty) {
                $userPrefs['bill_reminder_sent'] = $pruned;
                $owner->forceFill(['preferences' => $userPrefs])->save();
            }

            return $result;
        });
    }
}

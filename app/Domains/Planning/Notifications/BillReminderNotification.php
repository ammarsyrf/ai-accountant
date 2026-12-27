<?php

declare(strict_types=1);

namespace App\Domains\Planning\Notifications;

use App\Domains\Planning\Services\BillReminderDeliveryService;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Privacy-minimal queued reminder for recurring bills.
 * Never includes monetary amounts, account numbers, or balances.
 */
final class BillReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $billName,
        public readonly string $dueDate,
        public readonly string $origin,
        public readonly string $urgency,
        public readonly int $billId = 0,
        public readonly string $dedupKey = '',
        public readonly int $userId = 0,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User) {
            return [];
        }

        if ($this->billId > 0 && $this->dedupKey !== '') {
            $delivery = app(BillReminderDeliveryService::class);
            if (! $delivery->shouldDeliver($notifiable, $this->billId, $this->dueDate, $this->dedupKey)) {
                $delivery->markCancelled($notifiable, $this->dedupKey);

                return [];
            }
        }

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $isPattern = $this->origin === 'pattern_estimate';
        $subject = $isPattern
            ? "Perkiraan tagihan rutin: {$this->billName}"
            : "Pengingat tagihan rutin: {$this->billName}";

        $originNote = $isPattern
            ? 'Ini adalah perkiraan dari pola transaksi sebelumnya, bukan tagihan resmi atau bukti belum dibayar.'
            : 'Tagihan rutin aktif ini belum ditandai lunas.';

        $urgencyLabel = $this->urgency === 'past_estimate'
            ? 'Perkiraan tanggal terlewat'
            : 'Perkiraan tanggal mendatang';

        return (new MailMessage)
            ->subject($subject)
            ->line($originNote)
            ->line("{$urgencyLabel}: {$this->dueDate}")
            ->line('Nominal dan detail rekening tidak dicantumkan demi privasi.')
            ->action('Tinjau di AI Accountant', url('/planning#bills-heading'));
    }

    public function failed(\Throwable $e): void
    {
        Log::warning('bill_reminder.delivery.failed', [
            'user_id' => $this->userId,
            'bill_id' => $this->billId,
            'channel' => 'email',
            'error' => class_basename($e),
        ]);

        if ($this->userId > 0 && $this->dedupKey !== '') {
            $user = User::query()->find($this->userId);
            if ($user !== null) {
                app(BillReminderDeliveryService::class)->markFailed($user, $this->dedupKey, class_basename($e));
            }
        }
    }
}

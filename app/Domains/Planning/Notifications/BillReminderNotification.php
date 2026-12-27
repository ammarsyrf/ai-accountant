<?php

declare(strict_types=1);

namespace App\Domains\Planning\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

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
}

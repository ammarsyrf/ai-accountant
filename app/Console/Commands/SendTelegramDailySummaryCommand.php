<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Assistant\Services\GroundedFinancialContextService;
use App\Domains\Planning\Services\RecurringBillService;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Sends a concise private daily summary to the configured Telegram owner chat.
 * Safe no-op until TELEGRAM_BOT_TOKEN, TELEGRAM_OWNER_CHAT_ID, and TELEGRAM_OWNER_USER_ID are set.
 */
final class SendTelegramDailySummaryCommand extends Command
{
    protected $signature = 'accountant:telegram-daily-summary';

    protected $description = 'Send a daily financial summary notification to the owner Telegram chat.';

    public function handle(
        GroundedFinancialContextService $contextService,
        RecurringBillService $bills,
    ): int {
        $botToken = (string) config('services.telegram.bot_token', '');
        $chatId = (string) config('services.telegram.owner_chat_id', '');
        $ownerId = (int) config('services.telegram.owner_user_id', 0);

        if ($botToken === '' || $chatId === '' || $ownerId <= 0) {
            $this->info('Telegram daily summary skipped (credentials not configured).');

            return self::SUCCESS;
        }

        $owner = User::query()->find($ownerId);
        if (! $owner instanceof User) {
            $this->warn('Telegram owner user not found.');

            return self::FAILURE;
        }

        $fromDate = now('Asia/Jakarta')->startOfMonth()->toDateString();
        $toDate = now('Asia/Jakarta')->toDateString();
        $ctx = $contextService->gather($owner, $fromDate, $toDate);
        $snap = $ctx['snapshot'];
        $upcomingCount = $bills->upcomingForOwner($owner, 3)->count();
        $base = (string) config('accountant.base_currency', 'IDR');

        $lines = [
            'Ringkasan Harian AI Accountant ('.now('Asia/Jakarta')->format('d/m/Y').')',
            "Pengeluaran: {$base} ".($snap['total_expenses'] ?? '0.00'),
            "Pemasukan: {$base} ".($snap['total_income'] ?? '0.00'),
            "Tagihan jatuh tempo ≤ 3 hari: {$upcomingCount}",
        ];

        $response = Http::timeout(10)->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
            'chat_id' => $chatId,
            'text' => implode("\n", $lines),
        ]);

        if (! $response->successful()) {
            $this->warn('Telegram API rejected daily summary with HTTP '.$response->status().'.');

            return self::FAILURE;
        }

        $this->info('Telegram daily summary sent.');

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Assistant;

use App\Domains\Assistant\Models\AiConversation;
use App\Domains\Assistant\Services\FinancialAssistantService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Owner-only private Telegram webhook foundation.
 * Fail-closed: rejects requests without valid X-Telegram-Bot-Api-Secret-Token
 * and rejects any Telegram sender whose ID is not explicitly allowed in config.
 * Never executes payments or writes directly to the ledger.
 */
final class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, FinancialAssistantService $assistant): JsonResponse
    {
        $configuredSecret = (string) config('services.telegram.webhook_secret', '');
        $providedSecret = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        if ($configuredSecret === '' || ! hash_equals($configuredSecret, $providedSecret)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized webhook token.'], 403);
        }

        $ownerTelegramId = (string) config('services.telegram.owner_chat_id', '');
        $ownerUserId = (int) config('services.telegram.owner_user_id', 0);
        $incomingChatId = (string) $request->input('message.chat.id', '');
        $text = trim((string) $request->input('message.text', ''));

        if ($ownerTelegramId === '' || $ownerUserId <= 0 || ! hash_equals($ownerTelegramId, $incomingChatId)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized Telegram sender.'], 403);
        }

        if ($text === '') {
            return response()->json(['ok' => true, 'reply' => null]);
        }

        // Idempotency guard for Telegram webhook retries.
        $updateId = $request->input('update_id');
        if ($updateId !== null && $updateId !== '') {
            $cacheKey = "tg_upd:{$ownerUserId}:{$updateId}";
            if (! Cache::add($cacheKey, true, now()->addHours(24))) {
                return response()->json(['ok' => true, 'duplicate' => true, 'reply' => null]);
            }
        }

        $owner = User::query()->find($ownerUserId);
        if (! $owner instanceof User) {
            return response()->json(['ok' => false, 'message' => 'Owner account not found.'], 404);
        }

        $conversation = AiConversation::query()->firstOrCreate(
            ['user_id' => $owner->id, 'title' => 'Telegram Assistant'],
            ['last_message_at' => now()],
        );

        $result = $assistant->ask($owner, $conversation, $text);
        $reply = (string) ($result['assistant_message']->content ?? 'Permintaan diterima.');

        $botToken = (string) config('services.telegram.bot_token', '');
        if ($botToken !== '') {
            Http::timeout(10)->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                'chat_id' => $incomingChatId,
                'text' => mb_substr($reply, 0, 4000),
            ]);
        }

        return response()->json([
            'ok' => true,
            'reply' => $reply,
        ]);
    }
}

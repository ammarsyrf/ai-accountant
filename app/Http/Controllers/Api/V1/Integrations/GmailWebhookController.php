<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Integrations;

use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Services\IntegrationService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GmailWebhookController extends Controller
{
    public function __invoke(Request $request, IntegrationService $integrations): JsonResponse
    {
        $configuredToken = config('services.gmail.pubsub_webhook_token');
        if (! is_string($configuredToken) || trim($configuredToken) === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Gmail Pub/Sub webhook token is not configured.',
            ], 503);
        }

        $providedToken = (string) ($request->query('token') ?? $request->header('X-Webhook-Token', ''));
        if ($providedToken === '' || ! hash_equals($configuredToken, $providedToken)) {
            return response()->json([
                'ok' => false,
                'message' => 'Invalid webhook token.',
            ], 403);
        }

        $encodedData = $request->input('message.data');
        if (! is_string($encodedData) || $encodedData === '') {
            return response()->json(['ok' => true, 'queued' => 0]);
        }

        $decoded = base64_decode($encodedData, true);
        if ($decoded === false) {
            return response()->json(['ok' => true, 'queued' => 0]);
        }

        $payload = json_decode($decoded, true);
        $email = is_array($payload) && is_string($payload['emailAddress'] ?? null)
            ? strtolower(trim($payload['emailAddress']))
            : '';

        if ($email === '') {
            return response()->json(['ok' => true, 'queued' => 0]);
        }

        $accounts = ConnectedAccount::query()
            ->with('owner')
            ->where('provider', IntegrationProvider::Gmail)
            ->where('status', ConnectionStatus::Active)
            ->whereRaw('LOWER(email_address) = ?', [$email])
            ->get();

        $queued = 0;
        foreach ($accounts as $account) {
            if ($account->owner !== null) {
                $integrations->queueSync($account->owner, $account, $request);
                $queued++;
            }
        }

        return response()->json([
            'ok' => true,
            'queued' => $queued,
        ]);
    }
}

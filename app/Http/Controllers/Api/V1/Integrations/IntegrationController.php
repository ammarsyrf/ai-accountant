<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Integrations;

use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Exceptions\IntegrationException;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Services\ConnectorRegistry;
use App\Domains\Integrations\Services\GmailWatchService;
use App\Domains\Integrations\Services\IntegrationService;
use App\Http\Controllers\Controller;
use App\Http\Resources\Integrations\ConnectedAccountResource;
use App\Http\Resources\Integrations\SyncRunResource;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class IntegrationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', ConnectedAccount::class);

        $accounts = ConnectedAccount::query()
            ->forOwner($user)
            ->orderBy('provider')
            ->orderBy('display_name')
            ->get();

        return ApiResponse::success([
            'items' => ConnectedAccountResource::collection($accounts)->resolve($request),
        ]);
    }

    public function show(Request $request, ConnectedAccount $connectedAccount): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $connectedAccount);

        return ApiResponse::success([
            'integration' => ConnectedAccountResource::make($connectedAccount)->resolve($request),
        ]);
    }

    public function connect(
        Request $request,
        string $provider,
        ConnectorRegistry $registry,
    ): JsonResponse|RedirectResponse {
        if (! IntegrationProvider::isOAuthEmailProvider($provider)) {
            throw new IntegrationException("Unsupported OAuth provider: {$provider}.");
        }

        $connector = $registry->forProvider($provider);
        $state = Str::random(40);
        $codeVerifier = Str::random(64);
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        $request->session()->put("oauth_state_{$provider}", [
            'state' => $state,
            'code_verifier' => $codeVerifier,
        ]);
        $request->session()->save();

        Cache::put("oauth_state:{$provider}:{$state}", [
            'user_id' => $request->user()->id,
            'state' => $state,
            'code_verifier' => $codeVerifier,
        ], now()->addMinutes(15));

        $url = $connector->authorizationUrl($state, $codeChallenge);

        if ($request->expectsJson()) {
            return ApiResponse::success(['authorization_url' => $url]);
        }

        return redirect()->away($url);
    }

    public function callback(
        Request $request,
        string $provider,
        ConnectorRegistry $registry,
        IntegrationService $service,
        GmailWatchService $watchService,
    ): JsonResponse|RedirectResponse {
        if (! IntegrationProvider::isOAuthEmailProvider($provider)) {
            throw new IntegrationException("Unsupported OAuth provider: {$provider}.");
        }

        /** @var User $user */
        $user = $request->user();

        if ($request->filled('error')) {
            if (! $request->expectsJson()) {
                return redirect()->route('integrations.index')->with('status', 'Otorisasi Gmail dibatalkan atau ditolak.');
            }

            throw new IntegrationException('OAuth authorization was denied or failed.');
        }

        $sessionKey = "oauth_state_{$provider}";
        $stored = $request->session()->pull($sessionKey);
        $incomingState = $request->string('state')->toString();
        $cached = $incomingState !== '' ? Cache::pull("oauth_state:{$provider}:{$incomingState}") : null;

        $sessionValid = is_array($stored)
            && is_string($stored['state'] ?? null)
            && $incomingState !== ''
            && hash_equals($stored['state'], $incomingState);

        $cacheValid = is_array($cached)
            && (int) ($cached['user_id'] ?? 0) === $user->id
            && is_string($cached['state'] ?? null)
            && $incomingState !== ''
            && hash_equals($cached['state'], $incomingState);

        if (! $sessionValid && ! $cacheValid) {
            if (! $request->expectsJson()) {
                return redirect()->route('integrations.index')->with('status', 'Sesi otorisasi Gmail sudah berakhir atau pernah digunakan. Silakan coba lagi dari halaman Koneksi Email jika belum terhubung.');
            }

            throw new IntegrationException('Invalid OAuth state parameter.');
        }

        $matchedState = $sessionValid ? $stored : $cached;

        $code = $request->string('code')->toString();
        if ($code === '') {
            if (! $request->expectsJson()) {
                return redirect()->route('integrations.index')->with('status', 'Kode otorisasi Gmail tidak ditemukan. Silakan ulangi koneksi.');
            }

            throw new IntegrationException('Missing OAuth authorization code.');
        }

        $connector = $registry->forProvider($provider);
        $payload = $connector->exchangeCode($code, (string) ($matchedState['code_verifier'] ?? ''));

        $account = $service->connectFromOAuth(
            owner: $user,
            provider: IntegrationProvider::from($provider),
            payload: $payload,
            request: $request,
        );

        if ($account->provider === IntegrationProvider::Gmail) {
            $watchService->register($account);
        }

        if ($request->expectsJson()) {
            return ApiResponse::success([
                'integration' => ConnectedAccountResource::make($account)->resolve($request),
            ]);
        }

        return redirect()->route('integrations.index')->with('status', "Connected {$account->display_name}.");
    }

    public function sync(
        Request $request,
        ConnectedAccount $connectedAccount,
        IntegrationService $service,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $connectedAccount);

        $syncRun = $service->queueSync($user, $connectedAccount, $request);

        return ApiResponse::success(
            data: ['sync_run' => SyncRunResource::make($syncRun)->resolve($request)],
            status: 202,
        );
    }

    public function syncRuns(Request $request, ConnectedAccount $connectedAccount): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $connectedAccount);

        $perPage = max(1, min(50, $request->integer('per_page', 20)));
        $paginator = $connectedAccount->syncRuns()->paginate($perPage);

        return ApiResponse::success(
            data: ['items' => SyncRunResource::collection($paginator->items())->resolve($request)],
            meta: [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        );
    }

    public function disconnect(
        Request $request,
        ConnectedAccount $connectedAccount,
        IntegrationService $service,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $connectedAccount);

        $disconnected = $service->disconnect($user, $connectedAccount, $request);

        return ApiResponse::success([
            'integration' => ConnectedAccountResource::make($disconnected)->resolve($request),
        ]);
    }
}

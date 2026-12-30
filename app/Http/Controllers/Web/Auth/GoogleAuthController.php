<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Identity\Enums\UserRole;
use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Integrations\Connectors\GmailOAuthConnector;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Exceptions\IntegrationException;
use App\Domains\Integrations\Services\GmailWatchService;
use App\Domains\Integrations\Services\IntegrationService;
use App\Domains\Transactions\Services\TransactionBootstrapper;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GoogleAuthController extends Controller
{
    private const SESSION_KEY = 'google_auth_oauth';

    public function redirect(Request $request, GmailOAuthConnector $connector): RedirectResponse
    {
        if ((string) config('services.gmail.client_id') === '' || (string) config('services.gmail.client_secret') === '') {
            return redirect()->route('login')->withErrors([
                'email' => 'Google OAuth belum dikonfigurasi. Isi GOOGLE_CLIENT_ID dan GOOGLE_CLIENT_SECRET di .env.',
            ]);
        }

        $state = Str::random(40);
        $codeVerifier = Str::random(64);
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        $request->session()->put(self::SESSION_KEY, [
            'state' => $state,
            'code_verifier' => $codeVerifier,
        ]);

        try {
            $url = $connector->authorizationUrl($state, $codeChallenge, route('auth.google.callback'), $connector->loginScopes());
        } catch (IntegrationException) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('login')->withErrors([
                'email' => 'Google OAuth belum dikonfigurasi. Isi GOOGLE_CLIENT_ID dan GOOGLE_CLIENT_SECRET di .env.',
            ]);
        }

        return redirect()->away($url);
    }

    public function callback(
        Request $request,
        GmailOAuthConnector $connector,
        IntegrationService $integrations,
        GmailWatchService $watchService,
        AccountingBootstrapper $accounting,
        TransactionBootstrapper $transactions,
        AuditLogger $audit,
    ): RedirectResponse {
        if ($request->filled('error')) {
            return redirect()->route('login')->withErrors([
                'email' => 'Otorisasi Google dibatalkan atau ditolak.',
            ]);
        }

        $stored = $request->session()->pull(self::SESSION_KEY);
        $incomingState = $request->string('state')->toString();

        if (! is_array($stored)
            || ! is_string($stored['state'] ?? null)
            || $incomingState === ''
            || ! hash_equals($stored['state'], $incomingState)
        ) {
            return redirect()->route('login')->withErrors([
                'email' => 'State OAuth Google tidak valid.',
            ]);
        }

        $code = $request->string('code')->toString();
        if ($code === '') {
            return redirect()->route('login')->withErrors([
                'email' => 'Kode otorisasi Google tidak ditemukan.',
            ]);
        }

        try {
            $payload = $connector->exchangeCode($code, (string) ($stored['code_verifier'] ?? ''), route('auth.google.callback'));
        } catch (IntegrationException) {
            return redirect()->route('login')->withErrors([
                'email' => 'Gagal menukar kode otorisasi Google.',
            ]);
        }

        $email = strtolower(trim((string) ($payload->emailAddress ?? '')));
        if ($email === '') {
            return redirect()->route('login')->withErrors([
                'email' => 'Akun Google tidak menyertakan alamat email.',
            ]);
        }

        $user = DB::transaction(function () use ($email, $payload, $accounting, $transactions): User {
            $existing = User::query()->where('email', $email)->first();
            if ($existing instanceof User) {
                $existing->forceFill(['last_login_at' => now()])->save();
                $transactions->ensureDefaultCashAccount($existing);

                return $existing;
            }

            $created = User::query()->create([
                'name' => $payload->displayName !== '' ? $payload->displayName : $email,
                'email' => $email,
                'password' => Str::random(32),
                'role' => UserRole::User->value,
                'timezone' => (string) config('accountant.display_timezone', 'Asia/Jakarta'),
                'locale' => 'id',
            ]);

            $created->forceFill([
                'email_verified_at' => now(),
                'last_login_at' => now(),
            ])->save();

            $accounting->bootstrapOwner($created);
            $transactions->bootstrapOwner($created);

            return $created;
        });

        Auth::login($user, true);
        $request->session()->regenerate();

        if (in_array('https://www.googleapis.com/auth/gmail.readonly', $payload->scopes, true)) {
            $account = $integrations->connectFromOAuth(
                owner: $user,
                provider: IntegrationProvider::Gmail,
                payload: $payload,
                request: $request,
            );

            // Register Gmail Pub/Sub watch immediately so connected users receive realtime push emails.
            try {
                $watchService->register($account);
            } catch (\Throwable) {
                // A watch failure must not block login; the daily renewal command will retry.
            }

            // Kick off the 90-day backfill immediately so the user's first
            // transactions appear without them having to press anything (FR-04/06).
            try {
                $integrations->queueSync($user, $account, $request);
            } catch (\Throwable) {
                // A sync that cannot be queued must not block login; the scheduler
                // will pick the account up on its next run.
            }
        }

        $audit->record(
            action: 'auth.login_google',
            actor: $user,
            auditable: $user,
            request: $request,
        );

        return redirect()->intended(route('foundation.status'));
    }
}

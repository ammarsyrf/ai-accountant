<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Transactions\Services\TransactionBootstrapper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class AuthenticatedSessionController extends Controller
{
    public function create(): Response
    {
        $demoAccounts = app()->environment('local')
            ? [
                ['label' => 'Superadmin', 'email' => 'superadmin@ai-accountant.local', 'password' => 'Superadmin123!'],
                ['label' => 'Admin', 'email' => 'admin@ai-accountant.local', 'password' => 'Admin123!'],
                ['label' => 'User', 'email' => 'user@ai-accountant.local', 'password' => 'User123!'],
            ]
            : [];

        return Inertia::render('Auth/Login', [
            'canRegister' => User::query()->count() === 0
                || (bool) config('accountant.allow_registration', false),
            'demoAccounts' => $demoAccounts,
        ]);
    }

    public function store(LoginRequest $request, AuditLogger $audit, TransactionBootstrapper $transactions): RedirectResponse
    {
        $request->ensureIsNotRateLimited();

        $credentials = $request->only(['email', 'password']);
        $remember = $request->boolean('remember');

        if (! Auth::attempt($credentials, $remember)) {
            RateLimiter::hit($request->throttleKey(), 60);

            $audit->record(
                action: 'auth.login_failed',
                actor: User::query()->where('email', $request->string('email')->lower()->toString())->first(),
                newValues: ['email' => $request->string('email')->lower()->toString()],
                request: $request,
            );

            throw ValidationException::withMessages([
                'email' => 'The provided credentials do not match our records.',
            ]);
        }

        RateLimiter::clear($request->throttleKey());
        $request->session()->regenerate();

        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->save();
        $transactions->ensureDefaultCashAccount($user);

        $audit->record(
            action: 'auth.login',
            actor: $user,
            auditable: $user,
            request: $request,
        );

        return redirect()->intended(route('foundation.status'));
    }

    public function destroy(Request $request, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            $audit->record(
                action: 'auth.logout',
                actor: $user,
                auditable: $user,
                request: $request,
            );
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}

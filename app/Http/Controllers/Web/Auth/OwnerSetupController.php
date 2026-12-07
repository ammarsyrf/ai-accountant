<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Transactions\Services\TransactionBootstrapper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\RegisterOwnerRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class OwnerSetupController extends Controller
{
    public function create(): Response|RedirectResponse
    {
        if (User::query()->count() > 0 && ! (bool) config('accountant.allow_registration', false)) {
            return redirect()->route('login');
        }

        return Inertia::render('Auth/Register');
    }

    public function store(
        RegisterOwnerRequest $request,
        AuditLogger $audit,
        AccountingBootstrapper $bootstrapper,
        TransactionBootstrapper $transactionBootstrapper,
    ): RedirectResponse {
        $user = DB::transaction(function () use ($request, $bootstrapper, $transactionBootstrapper): User {
            if (User::query()->lockForUpdate()->count() > 0 && ! (bool) config('accountant.allow_registration', false)) {
                abort(403, 'Owner account is already initialized.');
            }

            $owner = User::query()->create([
                'name' => $request->string('name')->trim()->toString(),
                'email' => $request->string('email')->lower()->toString(),
                'password' => $request->string('password')->toString(),
                'timezone' => (string) config('accountant.display_timezone', 'Asia/Jakarta'),
                'locale' => 'id',
            ]);

            $owner->forceFill(['last_login_at' => now()])->save();
            $bootstrapper->bootstrapOwner($owner);
            $transactionBootstrapper->bootstrapOwner($owner);

            return $owner;
        });

        $audit->record(
            action: 'owner.registered',
            actor: $user,
            auditable: $user,
            newValues: [
                'name' => $user->name,
                'email' => $user->email,
                'timezone' => $user->timezone,
            ],
            request: $request,
        );

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('foundation.status');
    }
}

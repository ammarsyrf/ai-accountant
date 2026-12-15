<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Settings;

use App\Domains\Identity\Models\AuditLog;
use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\UpdatePasswordRequest;
use App\Http\Requests\Identity\UpdateProfileRequest;
use App\Http\Resources\Identity\AuditLogResource;
use App\Http\Resources\Identity\UserResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $auditLogs = AuditLog::query()
            ->forOwner($user)
            ->latest('id')
            ->limit(15)
            ->get();

        return Inertia::render('Settings/Profile', [
            'user' => UserResource::make($user)->resolve($request),
            'auditLogs' => AuditLogResource::collection($auditLogs)->resolve($request),
            'timezones' => ['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura', 'UTC', 'Asia/Singapore'],
            'emailAccounts' => ConnectedAccount::query()->forOwner($user)
                ->where('status', '!=', ConnectionStatus::Disconnected->value)
                ->get(['provider', 'email_address', 'status', 'last_synced_at'])
                ->map(fn (ConnectedAccount $account): array => [
                    'provider' => $account->provider->value,
                    'email' => $account->email_address,
                    'status' => $account->status->value,
                    'last_synced_at' => $account->last_synced_at?->toIso8601String(),
                ])->values()->all(),
        ]);
    }

    public function update(UpdateProfileRequest $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $oldValues = [
            'name' => $user->name,
            'email' => $user->email,
            'timezone' => $user->timezone,
        ];

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'timezone' => $validated['timezone'],
        ])->save();

        $audit->record(
            action: 'profile.updated',
            actor: $user,
            auditable: $user,
            oldValues: $oldValues,
            newValues: [
                'name' => $user->name,
                'email' => $user->email,
                'timezone' => $user->timezone,
            ],
            request: $request,
        );

        return back()->with('status', 'Profile updated.');
    }

    public function updatePassword(UpdatePasswordRequest $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->forceFill([
            'password' => $request->string('password')->toString(),
        ])->save();

        $audit->record(
            action: 'password.updated',
            actor: $user,
            auditable: $user,
            request: $request,
        );

        return back()->with('status', 'Password updated.');
    }
}

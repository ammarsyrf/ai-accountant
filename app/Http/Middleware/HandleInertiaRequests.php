<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Reconciliation\Enums\ReconciliationMatchStatus;
use App\Domains\Reconciliation\Models\ReconciliationMatch;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Http\Resources\Identity\UserResource;
use App\Support\Inertia\EmailHealth;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user()
                    ? UserResource::make($request->user())->resolve($request)
                    : null,
            ],
            'flash' => [
                'status' => fn (): ?string => $request->session()->get('status'),
            ],
            'quickAddAccounts' => fn (): array => $request->user()
                ? FinancialAccount::query()
                    ->forOwner($request->user())
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name', 'account_type'])
                    ->map(fn (FinancialAccount $a): array => [
                        'id' => $a->id,
                        'name' => $a->name,
                        'account_type' => $a->account_type->value,
                    ])
                    ->values()
                    ->all()
                : [],
            'emailHealth' => fn (): array => EmailHealth::for($request->user()),
            'pendingReviewCount' => fn (): int => $request->user()
                ? ReconciliationMatch::query()
                    ->forOwner($request->user())
                    ->where('status', ReconciliationMatchStatus::NeedsReview)
                    ->count()
                : 0,
            'googleAuthAvailable' => fn (): bool => (string) config('services.gmail.client_id') !== ''
                && (string) config('services.gmail.client_secret') !== '',
            'googleRedirectUri' => fn (): string => route('auth.google.callback'),
            'baseCurrency' => fn (): string => $request->user()
                ? (string) (($request->user()->preferences['base_currency'] ?? null) ?: config('accountant.base_currency', 'IDR'))
                : (string) config('accountant.base_currency', 'IDR'),
            'supportedCurrencies' => fn (): array => array_values((array) config('ai.supported_currencies', ['IDR', 'USD'])),
        ];
    }
}

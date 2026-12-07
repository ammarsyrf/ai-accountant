<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domains\Accounting\Enums\AccountType;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Identity\Services\AuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\StoreChartOfAccountRequest;
use App\Http\Resources\Accounting\ChartOfAccountResource;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ChartOfAccountController extends Controller
{
    public function index(Request $request, AccountingBootstrapper $bootstrapper): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', ChartOfAccount::class);

        if (! ChartOfAccount::query()->forOwner($user)->exists()) {
            $bootstrapper->bootstrapOwner($user);
        }

        $accounts = ChartOfAccount::query()
            ->forOwner($user)
            ->orderBy('code')
            ->get();

        return ApiResponse::success([
            'items' => ChartOfAccountResource::collection($accounts)->resolve($request),
        ]);
    }

    public function store(StoreChartOfAccountRequest $request, AuditLogger $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $accountType = AccountType::from($validated['account_type']);

        $account = ChartOfAccount::query()->create([
            'user_id' => $user->id,
            'parent_id' => $validated['parent_id'] ?? null,
            'code' => trim((string) $validated['code']),
            'name' => trim((string) $validated['name']),
            'account_type' => $accountType,
            'normal_balance' => $accountType->defaultNormalBalance(),
            'currency_code' => (string) config('accountant.base_currency', 'IDR'),
            'is_system' => false,
            'is_active' => true,
        ]);

        $audit->record(
            action: 'account.created',
            actor: $user,
            auditable: $account,
            newValues: [
                'code' => $account->code,
                'name' => $account->name,
                'account_type' => $account->account_type->value,
            ],
            request: $request,
        );

        return ApiResponse::success(
            data: ['account' => ChartOfAccountResource::make($account)->resolve($request)],
            status: 201,
        );
    }
}

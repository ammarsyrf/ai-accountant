<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Transactions;

use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transactions\StoreFinancialAccountRequest;
use App\Http\Resources\Transactions\FinancialAccountResource;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class FinancialAccountController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', FinancialAccount::class);

        $accounts = FinancialAccount::query()
            ->forOwner($user)
            ->orderBy('name')
            ->get();

        return ApiResponse::success([
            'items' => FinancialAccountResource::collection($accounts)->resolve($request),
        ]);
    }

    public function store(StoreFinancialAccountRequest $request, FinancialAccountService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $account = $service->create($user, [
            'name' => $validated['name'],
            'account_type' => FinancialAccountType::from($validated['account_type']),
            'institution' => $validated['institution'] ?? null,
            'account_number' => $validated['account_number'] ?? null,
            'chart_of_account_id' => isset($validated['chart_of_account_id']) ? (int) $validated['chart_of_account_id'] : null,
            'opening_balance' => isset($validated['opening_balance']) ? (string) $validated['opening_balance'] : null,
            'opening_balance_date' => $validated['opening_balance_date'] ?? null,
        ]);

        return ApiResponse::success(
            data: ['financial_account' => FinancialAccountResource::make($account)->resolve($request)],
            status: 201,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domains\Accounting\Models\AccountingPeriod;
use App\Domains\Accounting\Services\AccountingPeriodService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\ReopenPeriodRequest;
use App\Http\Resources\Accounting\AccountingPeriodResource;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class AccountingPeriodController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', AccountingPeriod::class);

        $periods = AccountingPeriod::query()
            ->forOwner($user)
            ->orderByDesc('start_date')
            ->get();

        return ApiResponse::success([
            'items' => AccountingPeriodResource::collection($periods)->resolve($request),
        ]);
    }

    public function close(
        Request $request,
        AccountingPeriod $accountingPeriod,
        AccountingPeriodService $service,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $accountingPeriod);

        $closed = $service->close($accountingPeriod, $user);

        return ApiResponse::success([
            'period' => AccountingPeriodResource::make($closed)->resolve($request),
        ]);
    }

    public function reopen(
        ReopenPeriodRequest $request,
        AccountingPeriod $accountingPeriod,
        AccountingPeriodService $service,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $reopened = $service->reopen($accountingPeriod, $user, $request->string('reason')->toString());

        return ApiResponse::success([
            'period' => AccountingPeriodResource::make($reopened)->resolve($request),
        ]);
    }
}

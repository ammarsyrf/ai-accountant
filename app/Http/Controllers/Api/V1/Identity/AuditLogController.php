<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Domains\Identity\Models\AuditLog;
use App\Http\Controllers\Controller;
use App\Http\Resources\Identity\AuditLogResource;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', AuditLog::class);

        $perPage = max(1, min(50, $request->integer('per_page', 20)));

        $paginator = AuditLog::query()
            ->forOwner($user)
            ->latest('id')
            ->paginate($perPage);

        return ApiResponse::success(
            data: [
                'items' => AuditLogResource::collection($paginator->items())->resolve($request),
            ],
            meta: [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        );
    }

    public function show(Request $request, AuditLog $auditLog): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $auditLog);

        return ApiResponse::success([
            'audit_log' => AuditLogResource::make($auditLog)->resolve($request),
        ]);
    }
}

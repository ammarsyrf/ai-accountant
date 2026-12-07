<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Transactions;

use App\Domains\Transactions\Models\Category;
use App\Domains\Transactions\Services\TransactionBootstrapper;
use App\Http\Controllers\Controller;
use App\Http\Resources\Transactions\CategoryResource;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class CategoryController extends Controller
{
    public function index(Request $request, TransactionBootstrapper $bootstrapper): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', Category::class);

        if (! Category::query()->forOwner($user)->exists()) {
            $bootstrapper->bootstrapOwner($user);
        }

        $categories = Category::query()
            ->forOwner($user)
            ->orderBy('category_type')
            ->orderBy('name')
            ->get();

        return ApiResponse::success([
            'items' => CategoryResource::collection($categories)->resolve($request),
        ]);
    }
}

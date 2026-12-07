<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ingestion;

use App\Domains\Ingestion\Models\IngestionEvent;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Http\Controllers\Controller;
use App\Http\Resources\Ingestion\IngestionEventResource;
use App\Http\Resources\Ingestion\SourceMessageResource;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class IngestionController extends Controller
{
    public function messages(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', IngestionEvent::class);

        $query = SourceMessage::query()
            ->with('connectedAccount')
            ->whereHas('connectedAccount', fn ($q) => $q->where('user_id', $user->id))
            ->orderByDesc('received_at')
            ->orderByDesc('id');

        if ($request->filled('connected_account_id')) {
            $query->where('connected_account_id', (int) $request->input('connected_account_id'));
        }

        if ($request->filled('processing_status')) {
            $query->where('processing_status', (string) $request->input('processing_status'));
        }

        if ($request->filled('search')) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], (string) $request->input('search')).'%';
            $query->where(function ($sub) use ($term): void {
                $sub->where('sender', 'like', $term)
                    ->orWhere('subject', 'like', $term);
            });
        }

        $perPage = min(100, max(1, (int) $request->integer('per_page', 25)));
        $paginator = $query->paginate($perPage);

        return ApiResponse::success([
            'items' => SourceMessageResource::collection($paginator->items())->resolve($request),
        ], [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function events(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', IngestionEvent::class);

        $query = IngestionEvent::query()
            ->forOwner($user)
            ->orderByDesc('id');

        if ($request->filled('connected_account_id')) {
            $query->where('connected_account_id', (int) $request->input('connected_account_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        $perPage = min(100, max(1, (int) $request->integer('per_page', 25)));
        $paginator = $query->paginate($perPage);

        return ApiResponse::success([
            'items' => IngestionEventResource::collection($paginator->items())->resolve($request),
        ], [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\AI;

use App\Domains\AI\Models\ExtractionResult;
use App\Domains\AI\Services\AiBudgetGuard;
use App\Domains\AI\Services\AiExtractionPipelineService;
use App\Domains\Documents\Models\Document;
use App\Http\Controllers\Controller;
use App\Http\Resources\AI\ExtractionResultResource;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class AiExtractionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', ExtractionResult::class);

        $query = ExtractionResult::query()
            ->with('items')
            ->forOwner($user)
            ->orderByDesc('id');

        if ($request->filled('validation_status')) {
            $query->where('validation_status', (string) $request->input('validation_status'));
        }

        $perPage = min(100, max(1, (int) $request->integer('per_page', 25)));
        $paginator = $query->paginate($perPage);

        return ApiResponse::success([
            'items' => ExtractionResultResource::collection($paginator->items())->resolve($request),
        ], [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function extractDocument(
        Request $request,
        Document $document,
        AiExtractionPipelineService $pipeline,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $document);

        $result = $pipeline->extractFromDocument($user, $document, $request);

        return ApiResponse::success([
            'item' => (new ExtractionResultResource($result))->resolve($request),
        ], status: 201);
    }

    public function usage(Request $request, AiBudgetGuard $budgetGuard): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', ExtractionResult::class);

        return ApiResponse::success([
            'ai_enabled' => (bool) config('ai.enabled', false),
            'provider' => (string) config('ai.provider', 'gemini'),
            'model' => (string) config('ai.gemini.model', 'gemini-2.5-flash'),
            'usage' => $budgetGuard->todayUsage($user),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Assistant;

use App\Domains\Assistant\Models\AiConversation;
use App\Domains\Assistant\Models\AiMessage;
use App\Domains\Assistant\Services\FinancialAssistantService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class AssistantController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', AiConversation::class);

        $conversations = AiConversation::query()
            ->forOwner($user)
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(min(100, max(1, (int) $request->integer('per_page', 25))));

        return ApiResponse::success([
            'items' => collect($conversations->items())->map(fn (AiConversation $c): array => [
                'id' => $c->id,
                'title' => $c->title,
                'last_message_at' => $c->last_message_at?->toIso8601String(),
                'created_at' => $c->created_at?->toIso8601String(),
            ])->values()->all(),
        ], [
            'current_page' => $conversations->currentPage(),
            'last_page' => $conversations->lastPage(),
            'per_page' => $conversations->perPage(),
            'total' => $conversations->total(),
        ]);
    }

    public function store(Request $request, FinancialAssistantService $assistant): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('create', AiConversation::class);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
        ]);

        $conversation = $assistant->createConversation($user, $validated['title'], $request);

        return ApiResponse::success([
            'item' => [
                'id' => $conversation->id,
                'title' => $conversation->title,
                'last_message_at' => $conversation->last_message_at?->toIso8601String(),
                'created_at' => $conversation->created_at?->toIso8601String(),
            ],
        ], status: 201);
    }

    public function show(Request $request, AiConversation $aiConversation): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $aiConversation);

        $aiConversation->load('messages');

        return ApiResponse::success([
            'item' => [
                'id' => $aiConversation->id,
                'title' => $aiConversation->title,
                'last_message_at' => $aiConversation->last_message_at?->toIso8601String(),
                'messages' => $aiConversation->messages->map(fn (AiMessage $m): array => [
                    'id' => $m->id,
                    'role' => $m->role,
                    'content' => $m->content,
                    'citations' => $m->citations ?? [],
                    'model' => $m->model,
                    'total_tokens' => $m->total_tokens,
                    'created_at' => $m->created_at?->toIso8601String(),
                ])->values()->all(),
            ],
        ]);
    }

    public function ask(Request $request, AiConversation $aiConversation, FinancialAssistantService $assistant): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $aiConversation);

        $validated = $request->validate([
            'question' => ['required', 'string', 'max:2000'],
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $result = $assistant->ask(
            owner: $user,
            conversation: $aiConversation,
            question: $validated['question'],
            fromDate: $validated['from_date'] ?? null,
            toDate: $validated['to_date'] ?? null,
            request: $request,
        );

        $reply = $result['assistant_message'];

        return ApiResponse::success([
            'message' => [
                'id' => $reply->id,
                'role' => $reply->role,
                'content' => $reply->content,
                'citations' => $reply->citations ?? [],
                'model' => $reply->model,
                'total_tokens' => $reply->total_tokens,
                'created_at' => $reply->created_at?->toIso8601String(),
            ],
        ], status: 201);
    }
}

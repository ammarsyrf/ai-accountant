<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Assistant;

use App\Domains\Assistant\Models\AiConversation;
use App\Domains\Assistant\Models\AiMessage;
use App\Domains\Assistant\Services\FinancialAssistantService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class AssistantWorkspaceController extends Controller
{
    public function chat(Request $request, FinancialAssistantService $assistant): JsonResponse
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('create', AiConversation::class);
        $data = $request->validate([
            'conversation_id' => ['nullable', 'integer'],
            'question' => ['required', 'string', 'max:2000'],
        ]);

        $conversation = isset($data['conversation_id'])
            ? AiConversation::query()->forOwner($user)->findOrFail($data['conversation_id'])
            : $assistant->createConversation($user, mb_substr($data['question'], 0, 80), $request);
        $result = $assistant->ask($user, $conversation, $data['question'], request: $request);
        $reply = $result['assistant_message'];

        return response()->json([
            'conversation_id' => $conversation->id,
            'message' => ['id' => $reply->id, 'content' => $reply->content, 'citations' => $reply->citations ?? []],
        ]);
    }

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $conversations = AiConversation::query()
            ->with('messages')
            ->forOwner($user)
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return Inertia::render('Assistant/Index', [
            'conversations' => $conversations->map(fn (AiConversation $c): array => [
                'id' => $c->id,
                'title' => $c->title,
                'last_message_at' => $c->last_message_at?->toIso8601String(),
                'messages' => $c->messages->map(fn (AiMessage $m): array => [
                    'id' => $m->id,
                    'role' => $m->role,
                    'content' => $m->content,
                    'citations' => $m->citations ?? [],
                    'model' => $m->model,
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }

    public function ask(Request $request, FinancialAssistantService $assistant): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('create', AiConversation::class);

        $validated = $request->validate([
            'conversation_id' => ['nullable', 'integer'],
            'question' => ['required', 'string', 'max:2000'],
        ]);

        $conversation = null;
        if (isset($validated['conversation_id'])) {
            $conversation = AiConversation::query()->forOwner($user)->find($validated['conversation_id']);
        }

        if (! $conversation instanceof AiConversation) {
            $conversation = $assistant->createConversation(
                $user,
                mb_substr($validated['question'], 0, 80),
                $request,
            );
        }

        $assistant->ask($user, $conversation, $validated['question'], request: $request);

        return back()->with('status', 'Assistant answered using grounded financial records.');
    }

    public function destroyConversation(Request $request, AiConversation $aiConversation): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($aiConversation->isOwnedBy($user), 403);

        $aiConversation->delete();

        return back()->with('status', 'Percakapan dihapus.');
    }
}

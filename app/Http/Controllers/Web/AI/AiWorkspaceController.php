<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\AI;

use App\Domains\AI\Models\ExtractionResult;
use App\Domains\AI\Services\AiBudgetGuard;
use App\Domains\AI\Services\AiExtractionPipelineService;
use App\Domains\Documents\Models\Document;
use App\Http\Controllers\Controller;
use App\Http\Resources\AI\ExtractionResultResource;
use App\Http\Resources\Documents\DocumentResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class AiWorkspaceController extends Controller
{
    public function index(Request $request, AiBudgetGuard $budgetGuard): Response
    {
        /** @var User $user */
        $user = $request->user();

        $extractions = ExtractionResult::query()
            ->with('items')
            ->forOwner($user)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $documents = Document::query()
            ->forOwner($user)
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return Inertia::render('AI/Index', [
            'aiEnabled' => (bool) config('ai.enabled', false),
            'provider' => (string) config('ai.provider', 'gemini'),
            'model' => (string) config('ai.gemini.model', 'gemini-2.5-flash'),
            'usage' => $budgetGuard->todayUsage($user),
            'extractions' => ExtractionResultResource::collection($extractions)->resolve($request),
            'documents' => DocumentResource::collection($documents)->resolve($request),
        ]);
    }

    public function extractDocument(
        Request $request,
        Document $document,
        AiExtractionPipelineService $pipeline,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $document);

        $pipeline->extractFromDocument($user, $document, $request);

        return back()->with('status', 'Document extraction completed.');
    }
}

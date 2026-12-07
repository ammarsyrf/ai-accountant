<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Documents;

use App\Domains\Documents\Enums\DocumentType;
use App\Domains\Documents\Models\Document;
use App\Domains\Documents\Services\DocumentService;
use App\Http\Controllers\Controller;
use App\Http\Resources\Documents\DocumentResource;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class DocumentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', Document::class);

        $query = Document::query()
            ->forOwner($user)
            ->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('document_type')) {
            $query->where('document_type', (string) $request->input('document_type'));
        }

        $perPage = min(100, max(1, (int) $request->integer('per_page', 25)));
        $paginator = $query->paginate($perPage);

        return ApiResponse::success([
            'items' => DocumentResource::collection($paginator->items())->resolve($request),
        ], [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function store(Request $request, DocumentService $documents): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('create', Document::class);

        $validated = $request->validate([
            'file' => ['required', 'file'],
            'document_type' => ['nullable', 'string', Rule::in(array_column(DocumentType::cases(), 'value'))],
            'source_message_id' => ['nullable', 'integer'],
        ]);

        $document = $documents->upload(
            owner: $user,
            file: $validated['file'],
            type: DocumentType::tryFrom((string) ($validated['document_type'] ?? 'other')) ?? DocumentType::Other,
            sourceMessageId: isset($validated['source_message_id']) ? (int) $validated['source_message_id'] : null,
            request: $request,
        );

        return ApiResponse::success([
            'item' => (new DocumentResource($document))->resolve($request),
        ], status: 201);
    }

    public function show(Request $request, Document $document): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $document);

        return ApiResponse::success([
            'item' => (new DocumentResource($document))->resolve($request),
        ]);
    }

    public function download(Request $request, Document $document): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $document);

        $disk = Storage::disk($document->storage_disk);
        abort_unless($disk->exists($document->storage_path), 404);

        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $document->original_filename) ?: 'document';

        return $disk->download($document->storage_path, $safeName, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function reprocess(Request $request, Document $document, DocumentService $documents): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $document);

        $updated = $documents->reprocess($user, $document, $request);

        return ApiResponse::success([
            'item' => (new DocumentResource($updated))->resolve($request),
        ], status: 202);
    }
}

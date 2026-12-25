<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Documents;

use App\Domains\Documents\Enums\DocumentType;
use App\Domains\Documents\Models\Document;
use App\Domains\Documents\Services\DocumentService;
use App\Http\Controllers\Controller;
use App\Http\Resources\Documents\DocumentResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class DocumentWorkspaceController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $documents = Document::query()
            ->forOwner($user)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return Inertia::render('Documents/Index', [
            'documents' => DocumentResource::collection($documents)->resolve($request),
            'documentTypes' => array_column(DocumentType::cases(), 'value'),
        ]);
    }

    public function store(Request $request, DocumentService $documents): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('create', Document::class);

        $validated = $request->validate([
            'file' => ['required', 'file'],
            'document_type' => ['nullable', 'string', Rule::in(array_column(DocumentType::cases(), 'value'))],
            'pdf_password' => ['nullable', 'string', 'max:128'],
        ]);

        $pdfPassword = isset($validated['pdf_password']) && trim((string) $validated['pdf_password']) !== ''
            ? (string) $validated['pdf_password']
            : null;

        $document = $documents->upload(
            owner: $user,
            file: $validated['file'],
            type: DocumentType::tryFrom((string) ($validated['document_type'] ?? 'other')) ?? DocumentType::Other,
            request: $request,
            pdfPassword: $pdfPassword,
        );

        if ($document->status->value === 'failed' && $document->extraction_error) {
            return back()->withErrors(['file' => $document->extraction_error]);
        }

        return back()->with('status', $pdfPassword !== null
            ? 'Dokumen PDF berhasil diunggah dan diproses.'
            : 'Document uploaded and queued for extraction.');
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

    public function reprocess(Request $request, Document $document, DocumentService $documents): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $document);

        $documents->reprocess($user, $document, $request);

        return back()->with('status', 'Document queued for reprocessing.');
    }
}

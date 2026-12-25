<?php

declare(strict_types=1);

namespace App\Domains\Documents\Services;

use App\Domains\Documents\Enums\DocumentStatus;
use App\Domains\Documents\Enums\DocumentType;
use App\Domains\Documents\Exceptions\DocumentValidationException;
use App\Domains\Documents\Jobs\ProcessDocumentJob;
use App\Domains\Documents\Models\Document;
use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class DocumentService
{
    public function __construct(
        private readonly FileSignatureValidator $validator,
        private readonly AuditLogger $audit,
    ) {}

    public function upload(
        User $owner,
        UploadedFile $file,
        DocumentType $type = DocumentType::Other,
        ?int $sourceMessageId = null,
        ?Request $request = null,
        ?string $pdfPassword = null,
    ): Document {
        if ($sourceMessageId !== null) {
            $ownsSource = SourceMessage::query()
                ->whereKey($sourceMessageId)
                ->whereHas('connectedAccount', fn ($q) => $q->where('user_id', $owner->id))
                ->exists();

            if (! $ownsSource) {
                throw new DocumentValidationException('Referenced source message does not belong to you.');
            }
        }

        $validated = $this->validator->validate($file);
        $diskName = (string) config('documents.disk', 'documents');

        $directory = sprintf('owner-%d/%s', $owner->id, now()->utc()->format('Y/m'));
        $filename = Str::uuid()->toString().'.'.$validated['extension'];
        $storagePath = "{$directory}/{$filename}";

        Storage::disk($diskName)->putFileAs($directory, $file, $filename);

        $document = Document::query()->create([
            'user_id' => $owner->id,
            'source_message_id' => $sourceMessageId,
            'original_filename' => mb_substr($file->getClientOriginalName(), 0, 255),
            'storage_disk' => $diskName,
            'storage_path' => $storagePath,
            'mime_type' => $validated['mime_type'],
            'file_size' => $validated['file_size'],
            'checksum_sha256' => $validated['checksum_sha256'],
            'document_type' => $type,
            'status' => DocumentStatus::Uploaded,
        ]);

        $this->audit->record(
            action: 'document.uploaded',
            actor: $owner,
            auditable: $document,
            newValues: [
                'original_filename' => $document->original_filename,
                'mime_type' => $document->mime_type,
                'file_size' => $document->file_size,
                'checksum_sha256' => $document->checksum_sha256,
                'document_type' => $type->value,
            ],
            request: $request,
        );

        // Never persist PDF passwords in the database queue; process encrypted PDFs inline in memory.
        if ($pdfPassword !== null && $pdfPassword !== '') {
            ProcessDocumentJob::dispatchSync($document->id, $pdfPassword);
        } else {
            ProcessDocumentJob::dispatch($document->id);
        }

        return $document->fresh() ?? $document;
    }

    public function reprocess(User $owner, Document $document, ?Request $request = null): Document
    {
        if (! $document->isOwnedBy($owner)) {
            throw new DocumentValidationException('You do not own this document.');
        }

        $document->forceFill([
            'status' => DocumentStatus::Processing,
            'extraction_error' => null,
        ])->save();

        $this->audit->record(
            action: 'document.reprocess_queued',
            actor: $owner,
            auditable: $document,
            newValues: ['status' => DocumentStatus::Processing->value],
            request: $request,
        );

        ProcessDocumentJob::dispatch($document->id);

        return $document->fresh() ?? $document;
    }
}

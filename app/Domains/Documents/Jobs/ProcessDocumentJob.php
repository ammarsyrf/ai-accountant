<?php

declare(strict_types=1);

namespace App\Domains\Documents\Jobs;

use App\Domains\Documents\Enums\DocumentStatus;
use App\Domains\Documents\Models\Document;
use App\Domains\Documents\Services\DocumentExtractionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

final class ProcessDocumentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly int $documentId,
        public readonly ?string $pdfPassword = null,
    ) {}

    public function handle(DocumentExtractionService $extractor): void
    {
        $document = Document::query()->find($this->documentId);
        if (! $document instanceof Document) {
            return;
        }

        $document->forceFill([
            'status' => DocumentStatus::Processing,
            'extraction_error' => null,
        ])->save();

        try {
            $output = $extractor->extract($document, $this->pdfPassword);

            $document->forceFill([
                'status' => DocumentStatus::Extracted,
                'extracted_text' => $output->text,
                'extraction_metadata' => [
                    'method' => $output->method,
                    ...$output->metadata,
                ],
                'extracted_at' => now(),
            ])->save();
        } catch (Throwable $e) {
            $document->forceFill([
                'status' => DocumentStatus::Failed,
                'extraction_error' => mb_substr($e->getMessage(), 0, 1000),
            ])->save();
        }
    }
}

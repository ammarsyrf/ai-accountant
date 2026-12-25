<?php

declare(strict_types=1);

namespace App\Domains\Documents\Services;

use App\Domains\Documents\DTOs\DocumentExtractionOutput;
use App\Domains\Documents\Exceptions\DocumentValidationException;
use App\Domains\Documents\Extractors\CsvTextExtractor;
use App\Domains\Documents\Extractors\ImageOcrExtractor;
use App\Domains\Documents\Extractors\PdfTextExtractor;
use App\Domains\Documents\Models\Document;
use Illuminate\Support\Facades\Storage;

final class DocumentExtractionService
{
    public function __construct(
        private readonly PdfTextExtractor $pdfExtractor,
        private readonly CsvTextExtractor $csvExtractor,
        private readonly ImageOcrExtractor $imageExtractor,
    ) {}

    public function extract(Document $document, ?string $pdfPassword = null): DocumentExtractionOutput
    {
        $disk = Storage::disk($document->storage_disk);
        if (! $disk->exists($document->storage_path)) {
            throw new DocumentValidationException('Document file not found in private storage.');
        }

        $absolutePath = $disk->path($document->storage_path);
        $mimeType = $document->mime_type;

        if ($this->pdfExtractor->supports($mimeType)) {
            return $this->pdfExtractor->extract($absolutePath, $mimeType, $pdfPassword);
        }

        foreach ([$this->csvExtractor, $this->imageExtractor] as $extractor) {
            if ($extractor->supports($mimeType)) {
                return $extractor->extract($absolutePath, $mimeType);
            }
        }

        throw new DocumentValidationException("No extractor available for MIME type: {$mimeType}.");
    }
}

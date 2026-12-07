<?php

declare(strict_types=1);

namespace App\Domains\Documents\Extractors;

use App\Domains\Documents\Contracts\DocumentTextExtractorContract;
use App\Domains\Documents\Contracts\OcrEngineContract;
use App\Domains\Documents\DTOs\DocumentExtractionOutput;

final class ImageOcrExtractor implements DocumentTextExtractorContract
{
    public function __construct(
        private readonly OcrEngineContract $ocr,
    ) {}

    public function supports(string $mimeType): bool
    {
        return in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true);
    }

    public function extract(string $absolutePath, string $mimeType): DocumentExtractionOutput
    {
        $imageInfo = @getimagesize($absolutePath);
        $dimensions = is_array($imageInfo)
            ? ['width' => $imageInfo[0], 'height' => $imageInfo[1]]
            : [];

        $available = $this->ocr->isAvailable();
        $text = $available ? (string) ($this->ocr->recognize($absolutePath) ?? '') : '';

        return new DocumentExtractionOutput(
            text: $text,
            method: $available ? 'tesseract_ocr' : 'ocr_unavailable',
            metadata: [
                'ocr_available' => $available,
                'dimensions' => $dimensions,
                'character_count' => mb_strlen($text),
            ],
        );
    }
}

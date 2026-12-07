<?php

declare(strict_types=1);

namespace App\Domains\Documents\Extractors;

use App\Domains\Documents\Contracts\DocumentTextExtractorContract;
use App\Domains\Documents\DTOs\DocumentExtractionOutput;
use Smalot\PdfParser\Parser;

final class PdfTextExtractor implements DocumentTextExtractorContract
{
    public function supports(string $mimeType): bool
    {
        return $mimeType === 'application/pdf';
    }

    public function extract(string $absolutePath, string $mimeType): DocumentExtractionOutput
    {
        $parser = new Parser;
        $pdf = $parser->parseFile($absolutePath);
        $text = trim($pdf->getText());
        $pages = count($pdf->getPages());

        return new DocumentExtractionOutput(
            text: $text,
            method: 'pdfparser',
            metadata: [
                'pages' => $pages,
                'character_count' => mb_strlen($text),
            ],
        );
    }
}

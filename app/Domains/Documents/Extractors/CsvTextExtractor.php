<?php

declare(strict_types=1);

namespace App\Domains\Documents\Extractors;

use App\Domains\Documents\Contracts\DocumentTextExtractorContract;
use App\Domains\Documents\DTOs\DocumentExtractionOutput;
use SplFileObject;

final class CsvTextExtractor implements DocumentTextExtractorContract
{
    public function supports(string $mimeType): bool
    {
        return in_array($mimeType, ['text/csv', 'application/csv', 'text/plain'], true);
    }

    public function extract(string $absolutePath, string $mimeType): DocumentExtractionOutput
    {
        $file = new SplFileObject($absolutePath, 'r');
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY);

        $rows = [];
        $headers = [];
        $totalRows = 0;

        foreach ($file as $row) {
            if (! is_array($row) || $row === [null]) {
                continue;
            }

            $cells = array_map(static fn (mixed $v): string => trim((string) $v), $row);
            if ($totalRows === 0) {
                $headers = $cells;
            }
            if ($totalRows < 200) {
                $rows[] = implode(' | ', $cells);
            }
            $totalRows++;
        }

        $text = implode("\n", $rows);

        return new DocumentExtractionOutput(
            text: $text,
            method: 'csv_reader',
            metadata: [
                'row_count' => $totalRows,
                'headers' => $headers,
            ],
        );
    }
}

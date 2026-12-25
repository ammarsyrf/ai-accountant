<?php

declare(strict_types=1);

namespace App\Domains\Imports\Services;

use App\Domains\Accounting\Exceptions\LedgerException;
use SimpleXMLElement;
use ZipArchive;

final class XlsxReader
{
    /**
     * Read the first worksheet of an .xlsx file into [headers, rows] using ZipArchive + SimpleXML.
     *
     * @return array{0: list<string>, 1: list<array<string, string>>}
     */
    public function parse(string $absolutePath): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new LedgerException('Server tidak memiliki ekstensi PHP ZipArchive untuk membaca file XLSX.');
        }

        $zip = new ZipArchive;
        if ($zip->open($absolutePath) !== true) {
            throw new LedgerException('File XLSX tidak dapat dibuka atau rusak.');
        }

        try {
            $sharedStrings = $this->readSharedStrings($zip);
            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');

            if ($sheetXml === false) {
                // Fall back to the first worksheet found in xl/worksheets/.
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = (string) $zip->getNameIndex($i);
                    if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $name) === 1) {
                        $sheetXml = $zip->getFromName($name);
                        break;
                    }
                }
            }

            if ($sheetXml === false || trim($sheetXml) === '') {
                throw new LedgerException('Worksheet pertama pada file XLSX tidak ditemukan.');
            }

            $xml = @simplexml_load_string($sheetXml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            if (! $xml instanceof SimpleXMLElement) {
                throw new LedgerException('Format XML worksheet XLSX tidak valid.');
            }

            $rawRows = [];
            foreach ($xml->sheetData->row ?? [] as $rowNode) {
                $cells = [];
                foreach ($rowNode->c ?? [] as $cellNode) {
                    $ref = (string) ($cellNode['r'] ?? '');
                    $colIndex = $this->columnIndexFromRef($ref, count($cells));
                    $type = (string) ($cellNode['t'] ?? '');

                    if ($type === 's') {
                        $idx = (int) ($cellNode->v ?? -1);
                        $value = $sharedStrings[$idx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        $value = (string) ($cellNode->is->t ?? '');
                    } else {
                        $value = (string) ($cellNode->v ?? '');
                    }

                    $cells[$colIndex] = trim($value);
                }

                if ($cells === []) {
                    continue;
                }

                ksort($cells);
                $maxCol = max(array_keys($cells));
                $line = [];
                for ($c = 0; $c <= $maxCol; $c++) {
                    $line[] = $cells[$c] ?? '';
                }

                if (implode('', $line) === '') {
                    continue;
                }

                $rawRows[] = $line;
            }
        } finally {
            $zip->close();
        }

        if ($rawRows === []) {
            return [[], []];
        }

        $headers = array_values(array_map(static fn (string $v): string => trim($v), array_shift($rawRows)));
        $rows = [];

        foreach ($rawRows as $line) {
            $assoc = [];
            foreach ($headers as $colIndex => $header) {
                $key = $header !== '' ? $header : "column_{$colIndex}";
                $assoc[$key] = $line[$colIndex] ?? '';
            }
            $rows[] = $assoc;
        }

        return [$headers, $rows];
    }

    /**
     * @return list<string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        $xmlString = $zip->getFromName('xl/sharedStrings.xml');
        if ($xmlString === false || trim($xmlString) === '') {
            return [];
        }

        $xml = @simplexml_load_string($xmlString, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if (! $xml instanceof SimpleXMLElement) {
            return [];
        }

        $strings = [];
        foreach ($xml->si ?? [] as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;
            } else {
                $parts = [];
                foreach ($si->r ?? [] as $run) {
                    $parts[] = (string) ($run->t ?? '');
                }
                $strings[] = implode('', $parts);
            }
        }

        return $strings;
    }

    private function columnIndexFromRef(string $ref, int $fallback): int
    {
        if (preg_match('/^([A-Z]+)/i', $ref, $matches) !== 1) {
            return $fallback;
        }

        $letters = strtoupper($matches[1]);
        $index = 0;
        for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }
}

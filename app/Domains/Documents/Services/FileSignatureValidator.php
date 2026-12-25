<?php

declare(strict_types=1);

namespace App\Domains\Documents\Services;

use App\Domains\Documents\Exceptions\DocumentValidationException;
use Illuminate\Http\UploadedFile;

final class FileSignatureValidator
{
    /**
     * @return array{extension: string, mime_type: string, file_size: int, checksum_sha256: string}
     */
    public function validate(UploadedFile $file): array
    {
        if (! $file->isValid()) {
            throw new DocumentValidationException('Uploaded file is invalid or incomplete.');
        }

        $maxBytes = (int) config('documents.max_size_bytes', 10 * 1024 * 1024);
        $size = (int) $file->getSize();
        if ($size <= 0 || $size > $maxBytes) {
            throw new DocumentValidationException("File size must be between 1 byte and {$maxBytes} bytes.");
        }

        $extension = strtolower($file->getClientOriginalExtension());
        /** @var list<string> $allowedExtensions */
        $allowedExtensions = config('documents.allowed_extensions', []);
        if ($extension === '' || ! in_array($extension, $allowedExtensions, true)) {
            throw new DocumentValidationException("Unsupported file extension: {$extension}.");
        }

        $realPath = $file->getRealPath();
        if ($realPath === false || ! is_file($realPath)) {
            throw new DocumentValidationException('Uploaded temporary file is unreadable.');
        }

        $detectedMime = $this->detectMime($realPath, $extension);
        /** @var list<string> $allowedMimes */
        $allowedMimes = config('documents.allowed_mimes', []);
        if (! in_array($detectedMime, $allowedMimes, true)) {
            throw new DocumentValidationException("Unsupported MIME type: {$detectedMime}.");
        }

        $this->assertMagicSignature($realPath, $extension, $detectedMime);

        $checksum = hash_file('sha256', $realPath);
        if ($checksum === false) {
            throw new DocumentValidationException('Unable to compute SHA-256 checksum.');
        }

        return [
            'extension' => $extension,
            'mime_type' => $detectedMime,
            'file_size' => $size,
            'checksum_sha256' => $checksum,
        ];
    }

    private function detectMime(string $path, string $extension): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? (string) finfo_file($finfo, $path) : '';

        if ($extension === 'csv' && in_array($mime, ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel'], true)) {
            return 'text/csv';
        }

        if ($extension === 'xlsx' && in_array($mime, ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'], true)) {
            return 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        }

        return $mime;
    }

    private function assertMagicSignature(string $path, string $extension, string $mime): void
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new DocumentValidationException('Unable to inspect file signature.');
        }

        $header = fread($handle, 16) ?: '';
        fclose($handle);

        $valid = match ($extension) {
            'pdf' => $mime === 'application/pdf' && str_starts_with($header, '%PDF-'),
            'png' => $mime === 'image/png' && str_starts_with($header, "\x89PNG\r\n\x1a\n"),
            'jpg', 'jpeg' => $mime === 'image/jpeg' && str_starts_with($header, "\xFF\xD8\xFF"),
            'webp' => $mime === 'image/webp' && strlen($header) >= 12 && substr($header, 0, 4) === 'RIFF' && substr($header, 8, 4) === 'WEBP',
            'csv' => $this->isValidCsvContent($path),
            'xlsx' => $mime === 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' && str_starts_with($header, "PK\x03\x04"),
            default => false,
        };

        if (! $valid) {
            throw new DocumentValidationException("File content signature does not match .{$extension} format.");
        }
    }

    private function isValidCsvContent(string $path): bool
    {
        $sample = file_get_contents($path, false, null, 0, 8192);
        if ($sample === false || $sample === '') {
            return false;
        }

        if (str_contains($sample, "\0")) {
            return false;
        }

        return mb_check_encoding($sample, 'UTF-8');
    }
}

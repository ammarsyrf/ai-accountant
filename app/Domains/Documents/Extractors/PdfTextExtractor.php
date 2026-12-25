<?php

declare(strict_types=1);

namespace App\Domains\Documents\Extractors;

use App\Domains\Documents\Contracts\DocumentTextExtractorContract;
use App\Domains\Documents\DTOs\DocumentExtractionOutput;
use App\Domains\Documents\Exceptions\DocumentValidationException;
use Smalot\PdfParser\Parser;
use Symfony\Component\Process\Process;
use Throwable;

final class PdfTextExtractor implements DocumentTextExtractorContract
{
    public function supports(string $mimeType): bool
    {
        return $mimeType === 'application/pdf';
    }

    public function extract(string $absolutePath, string $mimeType, ?string $password = null): DocumentExtractionOutput
    {
        $tempDecrypted = null;
        $targetPath = $absolutePath;

        try {
            if ($password !== null && $password !== '') {
                $tempDecrypted = $this->tryDecryptWithQpdf($absolutePath, $password);
                if ($tempDecrypted !== null) {
                    $targetPath = $tempDecrypted;
                }
            }

            $parser = new Parser;
            $pdf = $parser->parseFile($targetPath);
            $text = trim($pdf->getText());
            $pages = count($pdf->getPages());

            return new DocumentExtractionOutput(
                text: $text,
                method: $tempDecrypted !== null ? 'qpdf+pdfparser' : 'pdfparser',
                metadata: [
                    'pages' => $pages,
                    'character_count' => mb_strlen($text),
                ],
            );
        } catch (DocumentValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            $msg = strtolower($e->getMessage());
            if (str_contains($msg, 'encrypt') || str_contains($msg, 'secured') || str_contains($msg, 'password')) {
                throw new DocumentValidationException(
                    'PDF terkunci password. Masukkan password yang benar (dan pastikan qpdf tersedia di server untuk membuka PDF terenkripsi).',
                    0,
                    $e,
                );
            }

            throw $e;
        } finally {
            if ($tempDecrypted !== null && is_file($tempDecrypted)) {
                @unlink($tempDecrypted);
            }
        }
    }

    private function tryDecryptWithQpdf(string $absolutePath, string $password): ?string
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'pdfdec_');
        if ($tmpFile === false) {
            return null;
        }

        $outPath = $tmpFile.'.pdf';
        @unlink($tmpFile);

        $process = new Process(['qpdf', "--password={$password}", '--decrypt', $absolutePath, $outPath]);
        $process->setTimeout((int) config('documents.ocr.timeout_seconds', 30));

        try {
            $process->run();
        } catch (Throwable) {
            return null;
        }

        if (! $process->isSuccessful() || ! is_file($outPath)) {
            $err = strtolower($process->getErrorOutput());
            if (str_contains($err, 'invalid password')) {
                throw new DocumentValidationException('Password PDF salah. Periksa kembali password e-Statement Anda.');
            }

            return null;
        }

        return $outPath;
    }
}

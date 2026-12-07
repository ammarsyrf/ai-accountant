<?php

declare(strict_types=1);

namespace App\Domains\Documents\Extractors;

use App\Domains\Documents\Contracts\OcrEngineContract;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final class TesseractOcrEngine implements OcrEngineContract
{
    public function isAvailable(): bool
    {
        $binary = (string) config('documents.ocr.tesseract_bin', 'tesseract');

        return is_file($binary) || (new ExecutableFinder)->find($binary) !== null;
    }

    public function recognize(string $absolutePath): ?string
    {
        if (! $this->isAvailable()) {
            return null;
        }

        $binary = (string) config('documents.ocr.tesseract_bin', 'tesseract');
        $timeout = (int) config('documents.ocr.timeout_seconds', 30);

        $process = new Process([$binary, $absolutePath, 'stdout', '--psm', '6']);
        $process->setTimeout($timeout);
        $process->run();

        if (! $process->isSuccessful()) {
            return null;
        }

        return trim($process->getOutput());
    }
}

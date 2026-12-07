<?php

declare(strict_types=1);

use App\Domains\Documents\Contracts\OcrEngineContract;
use App\Domains\Documents\Enums\DocumentStatus;
use App\Domains\Documents\Jobs\ProcessDocumentJob;
use App\Domains\Documents\Models\Document;
use App\Domains\Documents\Services\DocumentExtractionService;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

function buildMinimalPdf(string $text): string
{
    $stream = "BT /F1 12 Tf 72 720 Td ({$text}) Tj ET";
    $len = strlen($stream);

    $objects = [
        "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
        "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
        "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n",
        "4 0 obj\n<< /Length {$len} >>\nstream\n{$stream}\nendstream\nendobj\n",
        "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
    ];

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $obj) {
        $offsets[] = strlen($pdf);
        $pdf .= $obj;
    }

    $xrefPos = strlen($pdf);
    $pdf .= "xref\n0 6\n0000000000 65535 f \n";
    for ($i = 1; $i <= 5; $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }

    $pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

    return $pdf;
}

it('uploads CSV privately, validates checksum, and extracts rows deterministically', function (): void {
    Storage::fake('documents');
    Queue::fake();

    $owner = User::factory()->create();
    $csvContent = "date,description,amount\n2026-12-07,Coffee Shop,45000\n";
    $file = UploadedFile::fake()->createWithContent('statement.csv', $csvContent);

    $response = $this->actingAs($owner)->postJson('/api/v1/documents', [
        'file' => $file,
        'document_type' => 'csv_export',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.item.original_filename', 'statement.csv')
        ->assertJsonPath('data.item.document_type', 'csv_export')
        ->assertJsonPath('data.item.status', 'uploaded');

    $doc = Document::query()->firstOrFail();
    expect($doc->checksum_sha256)->toBe(hash('sha256', $csvContent));
    Storage::disk('documents')->assertExists($doc->storage_path);
    Queue::assertPushed(ProcessDocumentJob::class);

    (new ProcessDocumentJob($doc->id))->handle(app(DocumentExtractionService::class));

    $doc->refresh();
    expect($doc->status)->toBe(DocumentStatus::Extracted)
        ->and($doc->extracted_text)->toContain('Coffee Shop')
        ->and($doc->extraction_metadata['method'])->toBe('csv_reader')
        ->and($doc->extraction_metadata['row_count'])->toBe(2);
});

it('extracts text from uploaded PDF and OCR image, and handles reprocess', function (): void {
    Storage::fake('documents');

    $owner = User::factory()->create();

    $pdfFile = UploadedFile::fake()->createWithContent('invoice.pdf', buildMinimalPdf('Invoice INV-2026 IDR 750000'));
    $this->actingAs($owner)->postJson('/api/v1/documents', [
        'file' => $pdfFile,
        'document_type' => 'invoice',
    ])->assertCreated();

    $pdfDoc = Document::query()->where('original_filename', 'invoice.pdf')->firstOrFail();
    expect($pdfDoc->status)->toBe(DocumentStatus::Extracted)
        ->and($pdfDoc->extracted_text)->toContain('Invoice INV-2026 IDR 750000')
        ->and($pdfDoc->extraction_metadata['method'])->toBe('pdfparser');

    // Mock OCR engine for image upload
    app()->instance(OcrEngineContract::class, new class implements OcrEngineContract
    {
        public function isAvailable(): bool
        {
            return true;
        }

        public function recognize(string $absolutePath): ?string
        {
            return 'RECEIPT TOTAL IDR 99000';
        }
    });

    $pngFile = UploadedFile::fake()->image('receipt.png', 100, 100);
    $this->actingAs($owner)->postJson('/api/v1/documents', [
        'file' => $pngFile,
        'document_type' => 'receipt',
    ])->assertCreated();

    $imgDoc = Document::query()->where('original_filename', 'receipt.png')->firstOrFail();
    expect($imgDoc->status)->toBe(DocumentStatus::Extracted)
        ->and($imgDoc->extracted_text)->toBe('RECEIPT TOTAL IDR 99000')
        ->and($imgDoc->extraction_metadata['method'])->toBe('tesseract_ocr');

    Queue::fake();
    $this->actingAs($owner)
        ->postJson("/api/v1/documents/{$imgDoc->id}/reprocess")
        ->assertStatus(202)
        ->assertJsonPath('data.item.status', 'processing');

    Queue::assertPushed(ProcessDocumentJob::class);
});

it('rejects spoofed extension and invalid file signature on upload', function (): void {
    Storage::fake('documents');
    $owner = User::factory()->create();

    $spoofedPdf = UploadedFile::fake()->createWithContent('malicious.pdf', "\x00\x01\x02NOT_A_PDF_BINARY");

    $this->actingAs($owner)
        ->postJson('/api/v1/documents', [
            'file' => $spoofedPdf,
            'document_type' => 'invoice',
        ])
        ->assertStatus(422);

    expect(Document::query()->count())->toBe(0);
});

<?php

declare(strict_types=1);

return [
    'disk' => env('DOCUMENTS_DISK', 'documents'),

    'max_size_bytes' => 10 * 1024 * 1024, // 10 MB

    'allowed_extensions' => [
        'pdf',
        'csv',
        'xlsx',
        'jpg',
        'jpeg',
        'png',
        'webp',
    ],

    'allowed_mimes' => [
        'application/pdf',
        'text/csv',
        'text/plain',
        'application/csv',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/zip',
        'image/jpeg',
        'image/png',
        'image/webp',
    ],

    'ocr' => [
        'tesseract_bin' => env('TESSERACT_BIN', 'tesseract'),
        'pdftotext_bin' => env('PDFTOTEXT_BIN', 'pdftotext'),
        'timeout_seconds' => 30,
    ],
];

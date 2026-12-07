<?php

declare(strict_types=1);

use App\Domains\Documents\Models\Document;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('allows owner private download and blocks cross-owner access', function (): void {
    Storage::fake('documents');

    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    $csvFile = UploadedFile::fake()->createWithContent('private.csv', "date,amount\n2026-12-07,10000\n");
    $this->actingAs($owner)->postJson('/api/v1/documents', [
        'file' => $csvFile,
        'document_type' => 'csv_export',
    ])->assertCreated();

    $doc = Document::query()->firstOrFail();

    $this->actingAs($owner)
        ->get("/api/v1/documents/{$doc->id}/download")
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->actingAs($intruder)
        ->getJson("/api/v1/documents/{$doc->id}")
        ->assertForbidden();

    $this->actingAs($intruder)
        ->get("/api/v1/documents/{$doc->id}/download")
        ->assertForbidden();

    $this->actingAs($intruder)
        ->postJson("/api/v1/documents/{$doc->id}/reprocess")
        ->assertForbidden();

    $this->actingAs($intruder)
        ->get("/documents/{$doc->id}/download")
        ->assertForbidden();
});

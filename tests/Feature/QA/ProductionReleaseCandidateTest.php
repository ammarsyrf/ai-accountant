<?php

declare(strict_types=1);

use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Accounting\Models\JournalLine;
use App\Domains\Documents\Models\Document;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

it('backs up and restores database records and private documents with checksum and ledger invariants', function (): void {
    Storage::fake('documents');

    $owner = User::factory()->create();
    $bank = app(FinancialAccountService::class)->create($owner, [
        'name' => 'BCA Backup Test',
        'account_type' => FinancialAccountType::Bank,
        'opening_balance' => '2500000.00',
        'opening_balance_date' => '2026-12-01',
    ]);

    app(TransactionService::class)->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => '2026-12-06',
        'description' => 'Backup QA Expense',
        'amount' => '450000.00',
        'financial_account_id' => $bank->id,
        'auto_post' => true,
    ]);

    $csvFile = UploadedFile::fake()->createWithContent('qa.csv', "date,amount\n2026-12-06,-450000\n");
    $this->actingAs($owner)->postJson('/api/v1/documents', [
        'file' => $csvFile,
        'document_type' => 'csv_export',
    ])->assertCreated();

    $doc = Document::query()->firstOrFail();
    $backupDir = storage_path('app/private/qa_backup_test_'.uniqid());

    try {
        $this->artisan('accountant:backup-snapshot', ['path' => $backupDir])
            ->assertExitCode(0);

        // Simulate data and file loss
        Storage::disk('documents')->delete($doc->storage_path);
        Storage::disk('documents')->assertMissing($doc->storage_path);
        JournalLine::query()->delete();
        JournalEntry::query()->delete();
        expect(JournalEntry::query()->count())->toBe(0);

        // Restore from backup snapshot
        $this->artisan('accountant:backup-snapshot', [
            'path' => $backupDir,
            '--restore' => true,
        ])->assertExitCode(0);

        Storage::disk('documents')->assertExists($doc->storage_path);
        expect(JournalEntry::query()->count())->toBe(2);

        $this->artisan('accountant:verify-invariants')->assertExitCode(0);
    } finally {
        File::deleteDirectory($backupDir);
    }
});

it('enforces unauthenticated rejection across critical API endpoints and passes invariant audit', function (): void {
    $endpoints = [
        ['GET', '/api/v1/auth/user'],
        ['GET', '/api/v1/accounting/journals'],
        ['GET', '/api/v1/transactions'],
        ['GET', '/api/v1/wealth/overview'],
        ['GET', '/api/v1/integrations'],
        ['GET', '/api/v1/ingestion/messages'],
        ['GET', '/api/v1/documents'],
        ['GET', '/api/v1/ai/extractions'],
        ['GET', '/api/v1/reconciliation/matches'],
        ['GET', '/api/v1/imports'],
        ['GET', '/api/v1/reports/dashboard'],
        ['GET', '/api/v1/budgets'],
        ['GET', '/api/v1/financial-goals'],
        ['GET', '/api/v1/ai/conversations'],
    ];

    foreach ($endpoints as [$method, $uri]) {
        $this->json($method, $uri)->assertUnauthorized();
    }

    $this->artisan('accountant:verify-invariants')->assertExitCode(0);
});

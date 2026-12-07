<?php

declare(strict_types=1);

use App\Domains\Imports\Enums\ImportBatchStatus;
use App\Domains\Imports\Enums\ImportRowStatus;
use App\Domains\Imports\Models\ImportBatch;
use App\Domains\Imports\Models\ImportRow;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('supports CSV upload, preview, mapping, validation with visible errors, and idempotent commit', function (): void {
    Storage::fake('documents');

    $owner = User::factory()->create();
    $account = app(FinancialAccountService::class)->create($owner, [
        'name' => 'BCA Checking',
        'account_type' => FinancialAccountType::Bank,
        'opening_balance' => '0.00',
    ]);

    // 1. Create batch with opening balance before earliest transaction
    $createRes = $this->actingAs($owner)
        ->postJson('/api/v1/imports', [
            'source_account_id' => $account->id,
            'opening_balance_amount' => '1000000.00',
            'opening_balance_date' => '2026-12-01',
        ])
        ->assertCreated();

    $batchId = $createRes->json('data.item.id');

    // 2. Upload CSV with 2 valid rows and 1 invalid row
    $csv = implode("\n", [
        'tgl,ket,nominal,ref',
        '2026-12-02,Salary,5000000,REF-1',
        '2026-12-03,Lunch,-75000,REF-2',
        'bad-date,Broken Row,abc,REF-3',
    ]);
    $file = UploadedFile::fake()->createWithContent('history.csv', $csv);

    $this->actingAs($owner)
        ->postJson("/api/v1/imports/{$batchId}/upload", ['file' => $file])
        ->assertOk()
        ->assertJsonPath('data.item.totals.total_rows', 3);

    // 3. Preview
    $this->actingAs($owner)
        ->postJson("/api/v1/imports/{$batchId}/preview")
        ->assertOk()
        ->assertJsonPath('data.headers.0', 'tgl')
        ->assertJsonCount(3, 'data.rows');

    // 4. Mapping
    $this->actingAs($owner)
        ->putJson("/api/v1/imports/{$batchId}/mapping", [
            'date' => 'tgl',
            'description' => 'ket',
            'amount' => 'nominal',
            'reference' => 'ref',
        ])
        ->assertOk()
        ->assertJsonPath('data.item.status', ImportBatchStatus::Mapped->value);

    // 5. Validate -> invalid row remains visible with errors
    $this->actingAs($owner)
        ->postJson("/api/v1/imports/{$batchId}/validate")
        ->assertOk()
        ->assertJsonPath('data.item.totals.valid_rows', 2)
        ->assertJsonPath('data.item.totals.invalid_rows', 1);

    $invalidRow = ImportRow::query()
        ->where('import_batch_id', $batchId)
        ->where('row_number', 3)
        ->firstOrFail();
    expect($invalidRow->status)->toBe(ImportRowStatus::Invalid)
        ->and($invalidRow->validation_errors)->not->toBeEmpty();

    // 6. Commit + Idempotent re-commit
    $this->actingAs($owner)
        ->postJson("/api/v1/imports/{$batchId}/commit", ['auto_post' => true])
        ->assertOk()
        ->assertJsonPath('data.item.status', ImportBatchStatus::Committed->value)
        ->assertJsonPath('data.item.totals.committed_rows', 2);

    $this->actingAs($owner)
        ->postJson("/api/v1/imports/{$batchId}/commit", ['auto_post' => true])
        ->assertOk();

    expect(Transaction::query()->where('user_id', $owner->id)->count())->toBe(2)
        ->and((string) $account->fresh()->opening_balance)->toBe('1000000.00');

    // 7. Re-importing same CSV in a second batch flags rows as duplicate
    $batch2Res = $this->actingAs($owner)
        ->postJson('/api/v1/imports', ['source_account_id' => $account->id])
        ->assertCreated();
    $batch2Id = $batch2Res->json('data.item.id');

    $this->actingAs($owner)
        ->postJson("/api/v1/imports/{$batch2Id}/upload", [
            'file' => UploadedFile::fake()->createWithContent('history-dup.csv', $csv),
        ])->assertOk();

    $this->actingAs($owner)
        ->putJson("/api/v1/imports/{$batch2Id}/mapping", [
            'date' => 'tgl',
            'description' => 'ket',
            'amount' => 'nominal',
            'reference' => 'ref',
        ])->assertOk();

    $this->actingAs($owner)
        ->postJson("/api/v1/imports/{$batch2Id}/validate")
        ->assertOk()
        ->assertJsonPath('data.item.totals.duplicate_rows', 2)
        ->assertJsonPath('data.item.totals.valid_rows', 0);

    // Cancel uncommitted batch2
    $this->actingAs($owner)
        ->postJson("/api/v1/imports/{$batch2Id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.item.status', ImportBatchStatus::Cancelled->value);

    // Cannot cancel committed batch 1
    $this->actingAs($owner)
        ->postJson("/api/v1/imports/{$batchId}/cancel")
        ->assertStatus(422);
});

it('prevents opening balance double-counting and blocks cross-owner access', function (): void {
    Storage::fake('documents');

    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    $accountWithOb = app(FinancialAccountService::class)->create($owner, [
        'name' => 'Existing OB Account',
        'account_type' => FinancialAccountType::Bank,
        'opening_balance' => '500000.00',
        'opening_balance_date' => '2026-12-01',
    ]);

    // Reject creating batch with a second opening balance on account that already has one
    $this->actingAs($owner)
        ->postJson('/api/v1/imports', [
            'source_account_id' => $accountWithOb->id,
            'opening_balance_amount' => '200000.00',
            'opening_balance_date' => '2026-12-01',
        ])
        ->assertStatus(422);

    // Account with 0 OB: reject ending balance date that comes AFTER imported historical rows
    $zeroObAccount = app(FinancialAccountService::class)->create($owner, [
        'name' => 'Zero OB Account',
        'account_type' => FinancialAccountType::Bank,
        'opening_balance' => '0.00',
    ]);

    $batchId = $this->actingAs($owner)
        ->postJson('/api/v1/imports', [
            'source_account_id' => $zeroObAccount->id,
            'opening_balance_amount' => '900000.00',
            'opening_balance_date' => '2026-12-10',
        ])
        ->assertCreated()
        ->json('data.item.id');

    $this->actingAs($owner)
        ->postJson("/api/v1/imports/{$batchId}/upload", [
            'file' => UploadedFile::fake()->createWithContent('stmt.csv', "date,desc,amt\n2026-12-05,Coffee,-50000\n"),
        ])->assertOk();

    $this->actingAs($owner)
        ->putJson("/api/v1/imports/{$batchId}/mapping", [
            'date' => 'date',
            'description' => 'desc',
            'amount' => 'amt',
        ])->assertOk();

    $this->actingAs($owner)
        ->postJson("/api/v1/imports/{$batchId}/validate")
        ->assertStatus(422);

    // Cross-owner guard
    $batch = ImportBatch::query()->findOrFail($batchId);
    $this->actingAs($intruder)
        ->getJson("/api/v1/imports/{$batch->id}")
        ->assertForbidden();

    $this->actingAs($owner)
        ->get('/imports')
        ->assertOk();
});

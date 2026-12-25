<?php

declare(strict_types=1);

namespace App\Domains\Imports\Services;

use App\Domains\Accounting\DTOs\JournalLineData;
use App\Domains\Accounting\DTOs\PostJournalData;
use App\Domains\Accounting\Exceptions\LedgerException;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Accounting\Services\LedgerPostingService;
use App\Domains\Documents\Services\FileSignatureValidator;
use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Imports\Enums\ImportBatchStatus;
use App\Domains\Imports\Enums\ImportRowStatus;
use App\Domains\Imports\Models\ImportBatch;
use App\Domains\Imports\Models\ImportRow;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Models\TransactionSource;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SplFileObject;

final class CsvImportService
{
    public function __construct(
        private readonly FileSignatureValidator $fileValidator,
        private readonly TransactionService $transactions,
        private readonly AccountingBootstrapper $accountingBootstrapper,
        private readonly LedgerPostingService $postingService,
        private readonly AuditLogger $audit,
    ) {}

    public function createBatch(
        User $owner,
        ?int $sourceAccountId = null,
        ?string $openingBalanceAmount = null,
        ?string $openingBalanceDate = null,
        ?Request $request = null,
    ): ImportBatch {
        $account = $this->resolveOwnedAccount($owner, $sourceAccountId);

        $openingAmount = null;
        if ($openingBalanceAmount !== null && trim($openingBalanceAmount) !== '') {
            $parsed = MoneyDecimal::of($openingBalanceAmount);
            if ($parsed->isNegative()) {
                throw new LedgerException('Opening balance cannot be negative.');
            }
            if ($parsed->isPositive()) {
                if (! $account instanceof FinancialAccount) {
                    throw new LedgerException('A source financial account is required to record an opening balance.');
                }
                if (MoneyDecimal::of((string) $account->opening_balance)->isPositive()) {
                    throw new LedgerException('Selected financial account already has an opening balance; avoid double-counting.');
                }
                $openingAmount = $parsed->toDatabaseString();
            }
        }

        $batch = ImportBatch::query()->create([
            'user_id' => $owner->id,
            'source_account_id' => $account?->id,
            'status' => ImportBatchStatus::Created,
            'opening_balance_amount' => $openingAmount,
            'opening_balance_date' => $openingAmount !== null
                ? ($openingBalanceDate ?? now()->utc()->toDateString())
                : null,
        ]);

        $this->audit->record(
            action: 'imports.batch_created',
            actor: $owner,
            auditable: $batch,
            newValues: ['source_account_id' => $account?->id],
            request: $request,
        );

        return $batch;
    }

    public function uploadCsv(
        User $owner,
        ImportBatch $batch,
        UploadedFile $file,
        ?Request $request = null,
    ): ImportBatch {
        $this->assertMutableBatch($owner, $batch);

        $validated = $this->fileValidator->validate($file);
        $ext = $validated['extension'];
        if (! in_array($ext, ['csv', 'xlsx'], true)) {
            throw new LedgerException('Only CSV and XLSX files are supported for historical import.');
        }

        $diskName = (string) config('documents.disk', 'documents');
        $directory = sprintf('owner-%d/imports/%s', $owner->id, now()->utc()->format('Y/m'));
        $filename = Str::uuid()->toString().".{$ext}";
        $storagePath = "{$directory}/{$filename}";

        Storage::disk($diskName)->putFileAs($directory, $file, $filename);
        $absolutePath = Storage::disk($diskName)->path($storagePath);

        [$headers, $rows] = $ext === 'xlsx'
            ? app(XlsxReader::class)->parse($absolutePath)
            : $this->parseCsvFile($absolutePath);

        return DB::transaction(function () use ($batch, $file, $diskName, $storagePath, $validated, $headers, $rows, $owner, $request): ImportBatch {
            $batch->rows()->delete();

            foreach ($rows as $index => $rowData) {
                ImportRow::query()->create([
                    'import_batch_id' => $batch->id,
                    'row_number' => $index + 1,
                    'raw_data' => $rowData,
                    'status' => ImportRowStatus::Pending,
                ]);
            }

            $totals = [
                'total_rows' => count($rows),
                'valid_rows' => 0,
                'invalid_rows' => 0,
                'duplicate_rows' => 0,
                'committed_rows' => 0,
            ];

            $batch->forceFill([
                'filename' => mb_substr($file->getClientOriginalName(), 0, 255),
                'storage_disk' => $diskName,
                'storage_path' => $storagePath,
                'checksum' => $validated['checksum_sha256'],
                'headers_json' => $headers,
                'totals' => $totals,
                'status' => ImportBatchStatus::Uploaded,
            ])->save();

            $this->audit->record(
                action: 'imports.csv_uploaded',
                actor: $owner,
                auditable: $batch,
                newValues: ['filename' => $batch->filename, 'total_rows' => count($rows)],
                request: $request,
            );

            return $batch->fresh() ?? $batch;
        });
    }

    /**
     * @return array{headers: list<string>, mapping: array<string, mixed>, totals: array<string, int>, rows: list<array<string, mixed>>}
     */
    public function preview(User $owner, ImportBatch $batch, int $limit = 25): array
    {
        if (! $batch->isOwnedBy($owner)) {
            throw new LedgerException('You do not own this import batch.');
        }

        $rows = $batch->rows()->limit(max(1, min(100, $limit)))->get();

        return [
            'headers' => $batch->headers_json ?? [],
            'mapping' => $batch->mapping_json ?? [],
            'totals' => $batch->totals ?? [],
            'rows' => $rows->map(fn (ImportRow $row): array => [
                'id' => $row->id,
                'row_number' => $row->row_number,
                'raw_data' => $row->raw_data,
                'normalized_data' => $row->normalized_data,
                'validation_errors' => $row->validation_errors ?? [],
                'status' => $row->status->value,
                'transaction_id' => $row->transaction_id,
            ])->values()->all(),
        ];
    }

    /**
     * @param  array<string, string|null>  $mapping
     */
    public function saveMapping(
        User $owner,
        ImportBatch $batch,
        array $mapping,
        ?Request $request = null,
    ): ImportBatch {
        $this->assertMutableBatch($owner, $batch);

        foreach (['date', 'description', 'amount'] as $required) {
            if (! isset($mapping[$required]) || trim((string) $mapping[$required]) === '') {
                throw new LedgerException("Column mapping for '{$required}' is required.");
            }
        }

        $batch->forceFill([
            'mapping_json' => $mapping,
            'status' => ImportBatchStatus::Mapped,
        ])->save();

        $this->audit->record(
            action: 'imports.mapping_saved',
            actor: $owner,
            auditable: $batch,
            newValues: ['mapping' => $mapping],
            request: $request,
        );

        return $batch->fresh() ?? $batch;
    }

    public function validateBatch(User $owner, ImportBatch $batch): ImportBatch
    {
        $this->assertMutableBatch($owner, $batch);

        $mapping = $batch->mapping_json;
        if (! is_array($mapping) || $mapping === []) {
            throw new LedgerException('Save column mapping before validating rows.');
        }

        $rows = $batch->rows()->get();
        $validCount = 0;
        $invalidCount = 0;
        $duplicateCount = 0;
        $seenInBatch = [];
        $earliestDate = null;

        DB::transaction(function () use ($owner, $batch, $mapping, $rows, &$validCount, &$invalidCount, &$duplicateCount, &$seenInBatch, &$earliestDate): void {
            foreach ($rows as $row) {
                [$normalized, $errors] = $this->normalizeAndValidateRow($row->raw_data, $mapping);

                if ($errors !== []) {
                    $row->forceFill([
                        'normalized_data' => $normalized,
                        'validation_errors' => $errors,
                        'status' => ImportRowStatus::Invalid,
                    ])->save();
                    $invalidCount++;

                    continue;
                }

                $duplicateKey = hash('sha256', implode('|', [
                    (string) $owner->id,
                    (string) ($batch->source_account_id ?? 0),
                    $normalized['transaction_date'],
                    $normalized['amount'],
                    strtolower(trim($normalized['description'])),
                    strtolower(trim((string) ($normalized['reference'] ?? ''))),
                ]));

                $alreadyCommitted = isset($seenInBatch[$duplicateKey])
                    || ImportRow::query()
                        ->where('duplicate_key', $duplicateKey)
                        ->where('status', ImportRowStatus::Committed)
                        ->whereHas('batch', fn ($q) => $q->where('user_id', $owner->id))
                        ->exists()
                    || TransactionSource::query()
                        ->where('source_type', 'import_row')
                        ->where('source_reference', $duplicateKey)
                        ->whereHas('transaction', fn ($q) => $q->where('user_id', $owner->id))
                        ->exists();

                if ($alreadyCommitted) {
                    $row->forceFill([
                        'normalized_data' => $normalized,
                        'validation_errors' => ['Duplicate of an already imported or committed row.'],
                        'duplicate_key' => $duplicateKey,
                        'status' => ImportRowStatus::Duplicate,
                    ])->save();
                    $duplicateCount++;

                    continue;
                }

                $seenInBatch[$duplicateKey] = true;
                if ($earliestDate === null || $normalized['transaction_date'] < $earliestDate) {
                    $earliestDate = $normalized['transaction_date'];
                }

                $row->forceFill([
                    'normalized_data' => $normalized,
                    'validation_errors' => null,
                    'duplicate_key' => $duplicateKey,
                    'status' => ImportRowStatus::Valid,
                ])->save();
                $validCount++;
            }

            if ($batch->opening_balance_amount !== null && $earliestDate !== null && $batch->opening_balance_date !== null) {
                $obDate = $batch->opening_balance_date->toDateString();
                if ($obDate > $earliestDate) {
                    throw new LedgerException(
                        "Opening balance date ({$obDate}) cannot be after earliest imported transaction ({$earliestDate}); do not import an ending balance as an opening balance.",
                    );
                }
            }

            $batch->forceFill([
                'status' => ImportBatchStatus::Validated,
                'totals' => [
                    'total_rows' => $rows->count(),
                    'valid_rows' => $validCount,
                    'invalid_rows' => $invalidCount,
                    'duplicate_rows' => $duplicateCount,
                    'committed_rows' => 0,
                ],
            ])->save();
        });

        return $batch->fresh() ?? $batch;
    }

    public function commitBatch(
        User $owner,
        ImportBatch $batch,
        bool $autoPost = false,
        ?Request $request = null,
    ): ImportBatch {
        if (! $batch->isOwnedBy($owner)) {
            throw new LedgerException('You do not own this import batch.');
        }

        if ($batch->status === ImportBatchStatus::Committed) {
            return $batch;
        }

        if ($batch->status === ImportBatchStatus::Cancelled) {
            throw new LedgerException('Cancelled import batches cannot be committed.');
        }

        if ($batch->status === ImportBatchStatus::Mapped) {
            $batch = $this->validateBatch($owner, $batch);
        }

        if ($batch->status !== ImportBatchStatus::Validated) {
            throw new LedgerException('Import batch must be validated before committing.');
        }

        return DB::transaction(function () use ($owner, $batch, $autoPost, $request): ImportBatch {
            if ($batch->opening_balance_amount !== null && MoneyDecimal::of((string) $batch->opening_balance_amount)->isPositive()) {
                $this->applyOpeningBalance($owner, $batch);
            }

            $validRows = $batch->rows()->where('status', ImportRowStatus::Valid)->get();
            $committedCount = 0;

            foreach ($validRows as $row) {
                $dupExists = $row->duplicate_key !== null
                    && ImportRow::query()
                        ->where('duplicate_key', $row->duplicate_key)
                        ->where('status', ImportRowStatus::Committed)
                        ->whereHas('batch', fn ($q) => $q->where('user_id', $owner->id))
                        ->exists();

                if ($dupExists) {
                    $row->forceFill([
                        'status' => ImportRowStatus::Duplicate,
                        'validation_errors' => ['Duplicate detected during commit.'],
                    ])->save();

                    continue;
                }

                $data = $row->normalized_data ?? [];
                $type = TransactionType::tryFrom((string) ($data['transaction_type'] ?? 'expense')) ?? TransactionType::Expense;

                $txn = $this->transactions->createManual($owner, [
                    'transaction_type' => $type,
                    'transaction_date' => (string) $data['transaction_date'],
                    'description' => (string) $data['description'],
                    'amount' => (string) $data['amount'],
                    'financial_account_id' => $batch->source_account_id,
                    'merchant_name' => $data['merchant'] ?? null,
                    'external_reference' => $data['reference'] ?? null,
                    'status' => TransactionStatus::Confirmed,
                    'auto_post' => $autoPost,
                    'source_type' => 'import_row',
                    'source_reference' => $row->duplicate_key,
                ]);

                $row->forceFill([
                    'status' => ImportRowStatus::Committed,
                    'transaction_id' => $txn->id,
                ])->save();

                $committedCount++;
            }

            $totals = $batch->totals ?? [];
            $totals['committed_rows'] = $committedCount;

            $batch->forceFill([
                'status' => ImportBatchStatus::Committed,
                'committed_at' => now(),
                'totals' => $totals,
            ])->save();

            $this->audit->record(
                action: 'imports.batch_committed',
                actor: $owner,
                auditable: $batch,
                newValues: ['committed_rows' => $committedCount],
                request: $request,
            );

            return $batch->fresh() ?? $batch;
        });
    }

    public function cancelBatch(User $owner, ImportBatch $batch, ?Request $request = null): ImportBatch
    {
        if (! $batch->isOwnedBy($owner)) {
            throw new LedgerException('You do not own this import batch.');
        }

        if ($batch->status === ImportBatchStatus::Committed) {
            throw new LedgerException('Committed import batches cannot be cancelled.');
        }

        $batch->forceFill([
            'status' => ImportBatchStatus::Cancelled,
        ])->save();

        $this->audit->record(
            action: 'imports.batch_cancelled',
            actor: $owner,
            auditable: $batch,
            newValues: ['status' => ImportBatchStatus::Cancelled->value],
            request: $request,
        );

        return $batch->fresh() ?? $batch;
    }

    private function applyOpeningBalance(User $owner, ImportBatch $batch): void
    {
        $account = $batch->sourceAccount;
        if (! $account instanceof FinancialAccount) {
            throw new LedgerException('Source financial account not found for opening balance.');
        }

        if (MoneyDecimal::of((string) $account->opening_balance)->isPositive()) {
            throw new LedgerException('Financial account already has an opening balance; avoid double-counting.');
        }

        if (! ChartOfAccount::query()->forOwner($owner)->exists()) {
            $this->accountingBootstrapper->bootstrapOwner($owner);
        }

        $openingAmount = MoneyDecimal::of((string) $batch->opening_balance_amount);
        $equityCoa = ChartOfAccount::query()->forOwner($owner)->where('code', '3100')->firstOrFail();
        $effectiveDateString = $batch->opening_balance_date?->toDateString() ?? now()->utc()->toDateString();
        $effectiveDate = CarbonImmutable::createFromFormat('Y-m-d', $effectiveDateString, 'UTC')->startOfDay();

        $account->forceFill([
            'opening_balance' => $openingAmount->toDatabaseString(),
            'opening_balance_date' => $effectiveDateString,
        ])->save();

        $this->postingService->post(
            $owner,
            new PostJournalData(
                entryDate: $effectiveDate,
                description: "Opening balance for {$account->name}",
                idempotencyKey: "opening-account:{$account->id}",
                lines: [
                    new JournalLineData($account->chart_of_account_id, $openingAmount, MoneyDecimal::zero()),
                    new JournalLineData($equityCoa->id, MoneyDecimal::zero(), $openingAmount),
                ],
                currencyCode: $account->currency_code,
            ),
        );
    }

    private function assertMutableBatch(User $owner, ImportBatch $batch): void
    {
        if (! $batch->isOwnedBy($owner)) {
            throw new LedgerException('You do not own this import batch.');
        }

        if (in_array($batch->status, [ImportBatchStatus::Committed, ImportBatchStatus::Cancelled], true)) {
            throw new LedgerException("Import batch in status '{$batch->status->value}' cannot be modified.");
        }
    }

    private function resolveOwnedAccount(User $owner, ?int $accountId): ?FinancialAccount
    {
        if ($accountId === null) {
            return null;
        }

        $account = FinancialAccount::query()->forOwner($owner)->find($accountId);
        if (! $account instanceof FinancialAccount) {
            throw new LedgerException('Selected financial account not found.');
        }

        return $account;
    }

    /**
     * @return array{0: list<string>, 1: list<array<string, string>>}
     */
    private function parseCsvFile(string $absolutePath): array
    {
        $file = new SplFileObject($absolutePath, 'r');
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);

        $headers = [];
        $rows = [];

        foreach ($file as $index => $line) {
            if (! is_array($line) || $line === [null]) {
                continue;
            }

            if ($index === 0) {
                $headers = array_values(array_map(static fn (mixed $v): string => trim((string) $v), $line));

                continue;
            }

            $assoc = [];
            foreach ($headers as $colIndex => $header) {
                $key = $header !== '' ? $header : "column_{$colIndex}";
                $assoc[$key] = isset($line[$colIndex]) ? trim((string) $line[$colIndex]) : '';
            }
            $rows[] = $assoc;
        }

        return [$headers, $rows];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $mapping
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function normalizeAndValidateRow(array $raw, array $mapping): array
    {
        $errors = [];

        $dateCol = (string) ($mapping['date'] ?? '');
        $descCol = (string) ($mapping['description'] ?? '');
        $amountCol = (string) ($mapping['amount'] ?? '');
        $typeCol = isset($mapping['type']) ? (string) $mapping['type'] : '';
        $refCol = isset($mapping['reference']) ? (string) $mapping['reference'] : '';
        $merchantCol = isset($mapping['merchant']) ? (string) $mapping['merchant'] : '';

        $rawDate = trim((string) ($raw[$dateCol] ?? ''));
        $parsedDate = $this->parseDate($rawDate);
        if ($parsedDate === null) {
            $errors[] = "Invalid date '{$rawDate}'. Expected YYYY-MM-DD or DD/MM/YYYY.";
        }

        $description = trim((string) ($raw[$descCol] ?? ''));
        if ($description === '') {
            $errors[] = 'Description is required.';
        }

        $rawAmount = trim((string) ($raw[$amountCol] ?? ''));
        $rawAmountClean = str_replace([',', ' '], ['', ''], $rawAmount);
        $isNegativeAmount = str_starts_with($rawAmountClean, '-');
        $absAmountStr = ltrim($rawAmountClean, '+-');
        $normalizedAmount = null;

        try {
            $decimal = MoneyDecimal::of($absAmountStr);
            if (! $decimal->isPositive()) {
                $errors[] = 'Amount must be greater than zero.';
            } else {
                $normalizedAmount = $decimal->toDatabaseString();
            }
        } catch (InvalidArgumentException) {
            $errors[] = "Invalid numeric amount '{$rawAmount}'.";
        }

        $rawType = $typeCol !== '' ? strtolower(trim((string) ($raw[$typeCol] ?? ''))) : '';
        $resolvedType = match ($rawType) {
            'income', 'credit', 'cr', 'in' => 'income',
            'expense', 'debit', 'db', 'out' => 'expense',
            'transfer' => 'transfer',
            'refund' => 'refund',
            '' => $isNegativeAmount ? 'expense' : 'income',
            default => null,
        };

        if ($resolvedType === null) {
            $errors[] = "Unsupported transaction type '{$rawType}'.";
        }

        $reference = $refCol !== '' ? trim((string) ($raw[$refCol] ?? '')) : '';
        $merchant = $merchantCol !== '' ? trim((string) ($raw[$merchantCol] ?? '')) : '';

        return [
            [
                'transaction_date' => $parsedDate,
                'description' => mb_substr($description, 0, 255),
                'amount' => $normalizedAmount,
                'transaction_type' => $resolvedType ?? 'expense',
                'reference' => $reference !== '' ? mb_substr($reference, 0, 255) : null,
                'merchant' => $merchant !== '' ? mb_substr($merchant, 0, 255) : null,
            ],
            $errors,
        ];
    }

    private function parseDate(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'Y/m/d'] as $format) {
            try {
                $parsed = CarbonImmutable::createFromFormat("!{$format}", $value, 'UTC');
                if ($parsed !== false && $parsed->format($format) === $value) {
                    return $parsed->toDateString();
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }
}

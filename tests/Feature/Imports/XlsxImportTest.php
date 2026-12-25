<?php

declare(strict_types=1);

use App\Domains\Imports\Services\CsvImportService;
use App\Domains\Imports\Services\XlsxReader;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Models\User;
use Illuminate\Http\UploadedFile;

it('parses and imports transactions from an XLSX bank statement', function (): void {
    $tmp = tempnam(sys_get_temp_dir(), 'xlsx_test_').'.xlsx';

    $zip = new ZipArchive;
    expect($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE))->toBeTrue();

    $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?>
<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="6" uniqueCount="6">
  <si><t>Tanggal</t></si>
  <si><t>Keterangan</t></si>
  <si><t>Nominal</t></si>
  <si><t>Tipe</t></si>
  <si><t>2026-12-25</t></si>
  <si><t>QRIS Kopi Kenangan</t></si>
</sst>');

    $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <sheetData>
    <row r="1">
      <c r="A1" t="s"><v>0</v></c>
      <c r="B1" t="s"><v>1</v></c>
      <c r="C1" t="s"><v>2</v></c>
      <c r="D1" t="s"><v>3</v></c>
    </row>
    <row r="2">
      <c r="A2" t="s"><v>4</v></c>
      <c r="B2" t="s"><v>5</v></c>
      <c r="C2"><v>28000</v></c>
      <c r="D2" t="inlineStr"><is><t>expense</t></is></c>
    </row>
  </sheetData>
</worksheet>');
    $zip->close();

    try {
        [$headers, $rows] = app(XlsxReader::class)->parse($tmp);
        expect($headers)->toBe(['Tanggal', 'Keterangan', 'Nominal', 'Tipe'])
            ->and($rows)->toHaveCount(1)
            ->and($rows[0]['Keterangan'])->toBe('QRIS Kopi Kenangan')
            ->and($rows[0]['Nominal'])->toBe('28000');

        $user = User::factory()->create();
        $account = app(FinancialAccountService::class)->create($user, [
            'name' => 'BCA',
            'institution' => 'Bank Central Asia',
            'account_type' => FinancialAccountType::Bank,
        ]);

        $svc = app(CsvImportService::class);
        $batch = $svc->createBatch($user, $account->id);
        $uploaded = new UploadedFile($tmp, 'mutasi-bca.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $batch = $svc->uploadCsv($user, $batch, $uploaded);

        expect($batch->headers_json)->toBe(['Tanggal', 'Keterangan', 'Nominal', 'Tipe'])
            ->and($batch->rows()->count())->toBe(1);

        $svc->saveMapping($user, $batch, [
            'date' => 'Tanggal',
            'description' => 'Keterangan',
            'amount' => 'Nominal',
            'type' => 'Tipe',
        ]);
        $validated = $svc->validateBatch($user, $batch);
        expect($validated->totals['valid_rows'])->toBe(1);

        $committed = $svc->commitBatch($user, $validated);
        expect($committed->totals['committed_rows'])->toBe(1);
    } finally {
        @unlink($tmp);
    }
});

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class EncryptLegacySensitiveColumnsCommand extends Command
{
    protected $signature = 'app:encrypt-legacy-sensitive-columns
        {--dry-run : Report how many rows would be encrypted without modifying the database}
        {--chunk=200 : Number of rows to process per chunk}';

    protected $description = 'Idempotently encrypt legacy plaintext sensitive columns in source_messages, extraction_results, extraction_items, and documents.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $chunkSize = max(1, (int) $this->option('chunk'));

        $targets = [
            'source_messages' => ['subject', 'snippet'],
            'extraction_results' => ['extracted_json'],
            'extraction_items' => ['raw_item_json'],
            'documents' => ['extracted_text'],
        ];

        $totalUpdated = 0;

        foreach ($targets as $table => $columns) {
            $tableUpdated = 0;

            DB::table($table)
                ->select(['id', ...$columns])
                ->orderBy('id')
                ->chunkById($chunkSize, function ($rows) use ($table, $columns, $dryRun, &$tableUpdated): void {
                    foreach ($rows as $row) {
                        $updates = [];

                        foreach ($columns as $column) {
                            $raw = $row->{$column};
                            if ($raw === null) {
                                continue;
                            }

                            $rawString = (string) $raw;
                            if ($this->isEncrypted($rawString)) {
                                continue;
                            }

                            $updates[$column] = Crypt::encryptString($rawString);
                        }

                        if ($updates !== []) {
                            $tableUpdated++;
                            if (! $dryRun) {
                                DB::table($table)->where('id', $row->id)->update($updates);
                            }
                        }
                    }
                });

            $totalUpdated += $tableUpdated;
            $mode = $dryRun ? 'would encrypt' : 'encrypted';
            $this->info("{$table}: {$mode} {$tableUpdated} row(s).");
        }

        $this->info(($dryRun ? '[DRY-RUN] Total rows to encrypt: ' : 'Total rows encrypted: ').$totalUpdated);

        return self::SUCCESS;
    }

    private function isEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
}

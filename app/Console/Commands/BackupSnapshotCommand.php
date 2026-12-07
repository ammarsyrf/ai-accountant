<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class BackupSnapshotCommand extends Command
{
    protected $signature = 'accountant:backup-snapshot {path : Directory path to write backup snapshot} {--restore : Restore snapshot from path into database and private documents disk}';

    protected $description = 'Create or restore a deterministic backup snapshot of financial tables and private documents.';

    /**
     * @var list<string>
     */
    private const TABLES = [
        'users',
        'chart_of_accounts',
        'accounting_periods',
        'categories',
        'merchants',
        'financial_accounts',
        'transactions',
        'transaction_sources',
        'journal_entries',
        'journal_lines',
        'assets',
        'asset_valuations',
        'liabilities',
        'liability_snapshots',
        'connected_accounts',
        'sync_cursors',
        'source_messages',
        'ingestion_events',
        'documents',
        'extraction_results',
        'extraction_items',
        'reconciliation_matches',
        'import_batches',
        'import_rows',
        'budgets',
        'financial_goals',
        'ai_conversations',
        'ai_messages',
        'audit_logs',
    ];

    public function handle(): int
    {
        $targetDir = rtrim((string) $this->argument('path'), '/\\');

        if ((bool) $this->option('restore')) {
            return $this->restore($targetDir);
        }

        return $this->backup($targetDir);
    }

    private function backup(string $targetDir): int
    {
        if (! is_dir($targetDir) && ! mkdir($targetDir, 0755, true)) {
            $this->error("Unable to create backup directory: {$targetDir}");

            return self::FAILURE;
        }

        $tablesData = [];
        foreach (self::TABLES as $table) {
            if (DB::getSchemaBuilder()->hasTable($table)) {
                $tablesData[$table] = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
            }
        }

        $diskName = (string) config('documents.disk', 'documents');
        $disk = Storage::disk($diskName);
        $filesManifest = [];
        $filesDir = $targetDir.DIRECTORY_SEPARATOR.'documents';

        foreach ($disk->allFiles() as $relativePath) {
            $content = $disk->get($relativePath);
            $dest = $filesDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
            $destDir = dirname($dest);
            if (! is_dir($destDir)) {
                mkdir($destDir, 0755, true);
            }
            file_put_contents($dest, $content);
            $filesManifest[$relativePath] = hash('sha256', $content);
        }

        $payload = [
            'version' => '1.0',
            'created_at' => now()->utc()->toIso8601String(),
            'tables' => $tablesData,
            'documents_manifest' => $filesManifest,
        ];

        file_put_contents(
            $targetDir.DIRECTORY_SEPARATOR.'snapshot.json',
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
        );

        $this->info('Backup snapshot written to '.$targetDir);

        return self::SUCCESS;
    }

    private function restore(string $targetDir): int
    {
        $snapshotPath = $targetDir.DIRECTORY_SEPARATOR.'snapshot.json';
        if (! is_file($snapshotPath)) {
            $this->error("Snapshot file not found: {$snapshotPath}");

            return self::FAILURE;
        }

        $payload = json_decode((string) file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR);
        $tablesData = is_array($payload['tables'] ?? null) ? $payload['tables'] : [];
        $filesManifest = is_array($payload['documents_manifest'] ?? null) ? $payload['documents_manifest'] : [];

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach (array_reverse(self::TABLES) as $table) {
                if (isset($tablesData[$table]) && DB::getSchemaBuilder()->hasTable($table)) {
                    DB::table($table)->delete();
                }
            }

            foreach (self::TABLES as $table) {
                $rows = $tablesData[$table] ?? [];
                if (is_array($rows) && $rows !== [] && DB::getSchemaBuilder()->hasTable($table)) {
                    foreach (array_chunk($rows, 100) as $chunk) {
                        DB::table($table)->insert($chunk);
                    }
                }
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $diskName = (string) config('documents.disk', 'documents');
        $disk = Storage::disk($diskName);
        $filesDir = $targetDir.DIRECTORY_SEPARATOR.'documents';

        foreach ($filesManifest as $relativePath => $expectedHash) {
            $src = $filesDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, (string) $relativePath);
            if (! is_file($src)) {
                $this->error("Missing backed up document file: {$relativePath}");

                return self::FAILURE;
            }
            $content = (string) file_get_contents($src);
            if (hash('sha256', $content) !== $expectedHash) {
                $this->error("Checksum mismatch during restore for: {$relativePath}");

                return self::FAILURE;
            }
            $disk->put((string) $relativePath, $content);
        }

        $this->info('Backup snapshot restored and verified.');

        return self::SUCCESS;
    }
}

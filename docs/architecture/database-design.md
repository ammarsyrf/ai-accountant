# Database Design — AI Accountant

## 1. Conventions
- Engine: MySQL 8.x InnoDB, `utf8mb4`.
- Monetary precision: `DECIMAL(20,2)` via `App\Support\Money\MoneyDecimal`.
- Timestamps: UTC di DB, ditampilkan `Asia/Jakarta`.
- Migration policy: seluruh perubahan skema baru wajib **additive** (tidak mengubah migration lama).

## 2. Core Entities & Status
- **Identity:** `users`, `user_settings`, `audit_logs` (immutable).
- **Accounting:** `chart_of_accounts` (`code` unique), `accounting_periods`, `journals`/`journal_entries`, `journal_lines`.
- **Transactions:** `financial_accounts`, `categories`, `merchants`, `transactions` (`confirmed` + `posted` dihitung di `Transaction::counted()`), `transaction_sources`.
- **Ingestion & AI:** `connected_accounts`, `sync_runs`, `sync_cursors`, `source_messages` (`subject`, `snippet`, `body_encrypted` terenkripsi), `ingestion_events`, `documents` (`extracted_text` terenkripsi), `extraction_results` (`extracted_json` terenkripsi), `extraction_items` (`raw_item_json` terenkripsi).
- **Imports, Reconciliation & Wealth:** `import_batches`, `import_rows`, `bank_statement_lines`, `reconciliation_sessions`, `reconciliation_matches`, `budgets`, `assets`, `liabilities`, `net_worth_snapshots`.

## 3. Foreign Keys & Hard Delete (K-04)
- Migration additive `2026_12_15_000002_cascade_user_foreign_keys_for_hard_delete.php` memastikan penghapusan `User` melakukan cascade bersih pada seluruh tabel domain tanpa terblokir `restrictOnDelete`.
- Posted ledger history tetap immutable selama penggunaan normal; koreksi memakai reversal journal.

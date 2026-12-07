# Database Design and Migration Plan

## 1. Conventions

-   MySQL 8+.
-   Use `DECIMAL(20,2)` for IDR amounts; never float/double for money.
-   Keep `currency_code CHAR(3)` even with IDR-only UI.
-   Use UTC timestamps; render in `Asia/Jakarta`.
-   Use UUID/ULID for externally referenced entities where useful;
    BIGINT is acceptable for high-volume internal rows.
-   Add `user_id` to owner-scoped tables or enforce ownership through a
    parent with strict policies.
-   Use foreign keys and explicit delete behavior.
-   Use unique constraints for provider external IDs and idempotency
    keys.

## 2. Table inventory

  ------------------------------------------------------------------------
  Group                   Tables                   Purpose
  ----------------------- ------------------------ -----------------------
  Identity                users                    Owner

  Integration             connected_accounts,      OAuth and sync state
                          sync_runs, sync_cursors  

  Ingestion               source_messages,         Source metadata and
                          ingestion_events         idempotency

  Documents               documents,               Files and parsing
                          extraction_results,      
                          extraction_items         

  Imports                 import_batches,          Historical imports
                          import_rows              

  Finance                 financial_accounts,      Normalized financial
                          categories, merchants,   records
                          transactions,            
                          transaction_sources      

  Accounting              chart_of_accounts,       Double-entry ledger
                          accounting_periods,      
                          journal_entries,         
                          journal_lines            

  Reconciliation          reconciliation_matches   Matching evidence

  Wealth                  assets,                  Wealth tracking
                          asset_valuations,        
                          liabilities,             
                          liability_snapshots      

  Planning                budgets, financial_goals Planning

  AI                      ai_conversations,        Assistant and usage
                          ai_messages,             
                          ai_usage_logs            

  System                  notifications,           Operations and audit
                          audit_logs               
  ------------------------------------------------------------------------

## 3. Key column specifications

### connected_accounts

-   id, user_id
-   provider (`gmail`, `outlook`, `bank`, `ewallet`, `marketplace`)
-   display_name, email_address, provider_account_id
-   access_token_encrypted, refresh_token_encrypted
-   token_expires_at, scopes (JSON)
-   status, last_synced_at
-   timestamps

Unique: `(user_id, provider, provider_account_id)` where provider
account ID is available.

### sync_runs

-   id, connected_account_id
-   started_at, finished_at
-   status, items_scanned, items_processed
-   error_code, error_message, correlation_id

### source_messages

-   id, connected_account_id
-   external_message_id, thread_id
-   sender, subject, received_at
-   snippet or sanitized metadata
-   payload_hash, processing_status

Unique: `(connected_account_id, external_message_id)`.

Avoid retaining full raw email bodies unless necessary and explicitly
configured.

### documents

-   id, user_id, source_message_id nullable
-   original_filename, storage_disk, storage_path
-   mime_type, file_size, checksum_sha256
-   document_type, status, retention_until
-   timestamps

### extraction_results

-   id, document_id nullable, source_message_id nullable
-   provider, model, prompt_version, schema_version
-   extracted_json, confidence, validation_status
-   error_code, processed_at

### import_batches / import_rows

Batch fields: user_id, source_account_id nullable, filename, checksum,
status, mapping_json, totals, committed_at. Row fields: import_batch_id,
row_number, raw_data, normalized_data, validation_errors, duplicate_key,
status, transaction_id nullable.

### financial_accounts

-   id, user_id, chart_of_account_id
-   name, institution, account_type
-   account_number_masked, currency_code
-   opening_balance, opening_balance_date
-   is_active

`current_balance` may be a cache only; ledger remains authoritative.

### transactions

-   id, user_id, financial_account_id nullable
-   category_id nullable, merchant_id nullable
-   transaction_type, transaction_date, description
-   amount DECIMAL(20,2), currency_code CHAR(3)
-   exchange_rate nullable, base_amount nullable
-   status, external_reference nullable
-   notes, created_at, updated_at

Indexes: `(user_id, transaction_date)`, `(user_id, status)`,
`(financial_account_id, transaction_date)`. Do not globally
unique-constrain amount/date/merchant; legitimate repeated purchases can
share those values.

### transaction_sources

-   id, transaction_id
-   source_type, source_id, source_reference
-   evidence_type, linked_at

Unique on the actual source identity to prevent linking the same
evidence twice.

### chart_of_accounts

-   id, user_id, parent_id nullable
-   code, name, account_type
-   normal_balance, is_system, is_active

Unique: `(user_id, code)`.

### journal_entries

-   id, user_id, transaction_id nullable
-   entry_number, entry_date, description
-   status (`draft`, `posted`, `reversed`)
-   reversal_of_id nullable, posted_at

### journal_lines

-   id, journal_entry_id, chart_of_account_id
-   debit DECIMAL(20,2), credit DECIMAL(20,2)
-   description

Enforce through application service and database transaction: - at least
two lines before posting; - debit total equals credit total; - one line
cannot have both debit and credit greater than zero; - posted journal
cannot be edited/deleted.

### assets and liabilities

Assets: user_id, name, asset_type, chart_of_account_id,
acquisition_date, acquisition_cost, currency_code, description. Asset
valuations: asset_id, valuation_date, value, currency_code,
valuation_method, source. Liabilities: user_id, name, liability_type,
chart_of_account_id, original_amount, currency_code, start_date,
due_date, status. Liability snapshots: liability_id, snapshot_date,
outstanding_amount, currency_code, source.

## 4. Migration order

1.  users/auth foundation
2.  connected_accounts
3.  sync_runs and sync_cursors
4.  source_messages and ingestion_events
5.  documents
6.  extraction_results and extraction_items
7.  import_batches and import_rows
8.  chart_of_accounts and accounting_periods
9.  categories and merchants
10. financial_accounts
11. transactions and transaction_sources
12. journal_entries and journal_lines
13. reconciliation_matches
14. assets and asset_valuations
15. liabilities and liability_snapshots
16. budgets and financial_goals
17. ai_conversations and ai_messages
18. ai_usage_logs, notifications, audit_logs

## 5. Seeders

-   Default chart of accounts.
-   Income and expense categories.
-   Asset and liability categories.
-   Default accounting period.
-   User preferences. Seeders must be idempotent.

## 6. Opening balance and import rules

-   Opening balance has an effective date and corresponding opening
    equity journal.
-   Do not import an ending balance as opening balance if the historical
    transactions that produce it are also imported.
-   Import flow: upload → parse → map columns → preview → validate →
    duplicate check → commit.
-   A batch must be idempotent; re-importing the same source must not
    duplicate committed transactions.
-   Invalid rows remain visible with errors and do not silently
    disappear.

## 7. Migration safety

-   Never drop financial data in a routine migration.
-   Prefer additive migrations.
-   Back up before destructive schema changes.
-   Rollback must not silently delete posted accounting records.

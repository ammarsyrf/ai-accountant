# Implementation Status

**Project:** AI Accountant\
**Specification:** v1.0\
**Current status:** M8 AI Engine complete; awaiting approval for M9\
**Current milestone:** M8 --- AI Engine (Complete)

## Approved decisions

-   Personal scope, single owner for V1.
-   Base currency IDR.
-   Localhost first.
-   Double-entry accounting plus wealth management.
-   Historical transaction import.
-   Multiple Gmail and Outlook accounts.
-   Email, invoice, bank, e-wallet, and marketplace sources.
-   Gemini provider abstraction.
-   Laravel + React/Inertia/TypeScript + MySQL.

## Status rules

-   `Not Started`: no implementation.
-   `In Progress`: work has begun but acceptance criteria are not all
    met.
-   `Blocked`: external dependency or unresolved issue prevents
    progress.
-   `Complete`: implementation, tests, regression, and documentation all
    verified.

## Milestone tracker

  Milestone               Status        Evidence / Notes
  ----------------------- ------------- ------------------------------
  M0 Foundation           Complete      Laravel 13.45 + React 19 + Inertia 3 + TS + MySQL 8.4 (3307); `php artisan test` (13 passed), `npx tsc --noEmit`, `npx vitest run` (1 passed), `npm run build`, `pint --test` passed. See `docs/M0-FOUNDATION.md`.
  M1 Identity/Security    Complete      Single-owner bootstrap `/register`, rate-limited `/login`, encrypted sessions, `/api/v1/auth/*` + `/api/v1/audit-logs`, `BelongsToOwner` + policies, `EncryptedCredential` + `SensitiveDataRedactor`, immutable `audit_logs`; `php artisan test` (23 passed, 143 assertions), `npx tsc --noEmit`, `npx vitest run` (2 passed), `npm run build`, `pint --test` passed.
  M2 Accounting           Complete      Default CoA + open period bootstrap (`AccountingBootstrapper`), `AccountingPeriodService` (close/reopen), `LedgerPostingService` (`DECIMAL(20,2)` balanced, idempotent, immutable), `ReversalService`, `/accounting` UI, `/api/v1/accounting/*`; `php artisan test` (31 passed, 204 assertions), `npx tsc --noEmit`, `npx vitest run` (3 passed), `npm run build`, `pint --test` passed.
  M3 Transactions         Complete      `financial_accounts`, `categories`, `merchants`, `transactions`, `transaction_sources`; `FinancialAccountService` (opening balance journal + ledger-derived balance), `TransactionService`, `TransactionPostingService` (income/expense/refund/transfer without P&L distortion + reversal), `/transactions` UI, `/api/v1/financial-accounts`, `/api/v1/categories`, `/api/v1/transactions*`; `php artisan test` (36 passed, 246 assertions), `npx tsc --noEmit`, `npx vitest run` (4 passed), `npm run build`, `pint --test` passed.
  M4 Wealth               Complete      `assets`, `asset_valuations`, `liabilities`, `liability_snapshots`; `AssetService` (prevents double-counting cash/bank/e-wallet accounts), `LiabilityService`, `NetWorthService` (`total_assets - total_liabilities` + dated history), `/wealth` UI, `/api/v1/wealth/*`; `php artisan test` (39 passed, 270 assertions), `npx tsc --noEmit`, `npx vitest run` (5 passed), `npm run build`, `pint --test` passed.
  M5 Integrations         Complete      `connected_accounts`, `sync_runs`, `sync_cursors`, OAuth 2.0 PKCE + encrypted tokens, `/integrations` UI, `/api/v1/integrations/*`.
  M6 Ingestion            Complete      `source_messages`, `ingestion_events`, `GmailMessageFetcher`, `OutlookMessageFetcher`, `EmailRelevanceFilter`, `EmailIngestionService` (cursor continuation & idempotency), `/ingestion` UI, `/api/v1/ingestion/*`; `php artisan test` (47 passed, 340 assertions), `npx tsc --noEmit`, `npx vitest run` (8 passed), `npm run build`, `pint --test` passed.
  M7 Documents            Complete      `documents` private disk (`serve: false`), `FileSignatureValidator` (MIME + magic bytes + SHA-256), `PdfTextExtractor` (`smalot/pdfparser`), `CsvTextExtractor`, `ImageOcrExtractor` (`TesseractOcrEngine`), `DocumentService`, `ProcessDocumentJob`, `/documents` UI, `/api/v1/documents*`; `php artisan test` (51 passed, 376 assertions), `npx tsc --noEmit`, `npx vitest run` (9 passed), `npm run build`, `pint --test` passed.
  M8 AI                   Complete      `extraction_results`, `extraction_items`, `ai_usage_logs`; `AiProviderContract`, `GeminiProvider` (prompt-injection defense + configurable model), `DeterministicExtractionFallback`, `ExtractionSchemaValidator`, `AiBudgetGuard`, `AiExtractionPipelineService`, `/ai` UI, `/api/v1/ai/*`; `php artisan test` (55 passed, 410 assertions), `npx tsc --noEmit`, `npx vitest run` (10 passed), `npm run build`, `pint --test` passed.
  M9 Reconciliation       Not Started   
  M10 Historical Import   Not Started   
  M11 Reports             Not Started   
  M12 Budgets             Not Started   
  M13 Assistant           Not Started   
  M14 Production QA       Not Started   

## Change log

-   v1.0: Initial approved product and technical baseline.
-   2026-12-07 (M0): Completed M0 foundation scaffold, MySQL 8.4 (`127.0.0.1:3307`) strict-mode setup, private `documents` disk, 13 modular domain directories, `MoneyDecimal`, `/api/v1/health`, Inertia `Foundation/Status`, and baseline automated tests.
-   2026-12-07 (M1): Completed authentication, single-owner registration bootstrap, encrypted sessions, Sanctum stateful `/api/v1` JSON envelopes, `OwnedResource`/`BelongsToOwner`/policies, `EncryptedCredential` + `SensitiveDataRedactor`, immutable `audit_logs`, React auth/profile UI, and 23 Pest + 2 Vitest automated tests.
-   2026-12-07 (M2): Completed Accounting Core (`chart_of_accounts`, `accounting_periods`, `journal_entries`, `journal_lines`), `AccountingBootstrapper`, `LedgerPostingService` (balanced, idempotent, immutable), `ReversalService`, `/accounting` Inertia UI, `/api/v1/accounting/*`, and 31 Pest + 3 Vitest automated tests.
-   2026-12-07 (M3): Completed Transaction Core (`categories`, `merchants`, `financial_accounts`, `transactions`, `transaction_sources`), `TransactionBootstrapper` + `CategoriesSeeder`, `FinancialAccountService` (masked account numbers, ledger-derived balances), `TransactionPostingService` (transfers excluded from income/expense, source traceability, reversal), `/transactions` UI, `/api/v1/transactions*`, and 36 Pest + 4 Vitest automated tests.
-   2026-12-07 (M4): Completed Wealth Core (`assets`, `asset_valuations`, `liabilities`, `liability_snapshots`), `AssetService` (double-counting guard), `LiabilityService`, `NetWorthService`, `/wealth` UI, `/api/v1/wealth/*`, and 39 Pest + 5 Vitest automated tests.
-   2026-12-07 (M5): Completed Integrations (`connected_accounts`, `sync_runs`, `sync_cursors`), `GmailOAuthConnector`, `OutlookOAuthConnector`, `OAuthTokenManager`, `IntegrationService`, `SyncConnectedAccountJob`, `/integrations` UI, `/api/v1/integrations/*`, and 44 Pest (306 assertions) + 6 Vitest automated tests.
-   2026-12-07 (M6): Completed Email Ingestion (`source_messages`, `ingestion_events`), `GmailMessageFetcher`, `OutlookMessageFetcher`, `EmailRelevanceFilter`, `EmailIngestionService` (cursor-based incremental sync & idempotency), `/ingestion` UI, `/api/v1/ingestion/*`, and 47 Pest (340 assertions) + 8 Vitest automated tests.
-   2026-12-07 (M7): Completed Document Pipeline (`documents` private disk, `smalot/pdfparser`, `FileSignatureValidator` MIME + magic-byte + SHA-256 checks, `PdfTextExtractor`, `CsvTextExtractor`, `ImageOcrExtractor`, `DocumentService`, `ProcessDocumentJob`, authorized private downloads), `/documents` UI, `/api/v1/documents*`, and 51 Pest (376 assertions) + 9 Vitest automated tests.
-   2026-12-07 (M8): Completed AI Engine (`extraction_results`, `extraction_items`, `ai_usage_logs`), `GeminiProvider` behind `AiProviderContract`, `DeterministicExtractionFallback`, `ExtractionSchemaValidator`, `AiBudgetGuard`, `AiExtractionPipelineService`, `/ai` UI, `/api/v1/ai/*`, and 55 Pest (410 assertions) + 10 Vitest automated tests.

Update this file at the end of every milestone. Never mark a milestone
complete based only on generated code; include test commands and
outcomes.

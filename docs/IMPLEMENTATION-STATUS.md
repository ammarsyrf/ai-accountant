# Implementation Status

**Project:** AI Accountant\
**Specification:** v1.0\
**Current status:** M14 V1 Release Candidate complete (M0 through M14 Complete)\
**Current milestone:** M14 --- Production QA (Complete)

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
  M9 Reconciliation       Complete      `reconciliation_matches`; `DeduplicationService` (priority 1-4 exact evidence & priority 5 fuzzy similarity), `ReconciliationService` (holds ambiguous/fuzzy matches in `needs_review`), `/reconciliation` UI, `/api/v1/reconciliation/*`; `php artisan test` (58 passed, 436 assertions), `npx tsc --noEmit`, `npx vitest run` (11 passed), `npm run build`, `pint --test` passed.
  M10 Historical Import   Complete      `import_batches`, `import_rows`; `CsvImportService` (upload, preview, column mapping, validation keeping error rows visible, idempotent commit, opening balance double-counting guard), `/imports` UI, `/api/v1/imports*`; `php artisan test` (60 passed, 475 assertions), `npx tsc --noEmit`, `npx vitest run` (12 passed), `npm run build`, `pint --test` passed.
  M11 Reports             Complete      `FinancialReportService` (ledger-reconciled Income Statement, balanced Balance Sheet, Cash Flow, Expense Analytics, Net Worth), `/reports` UI, `/api/v1/reports/*`; `php artisan test` (61 passed, 498 assertions), `npx tsc --noEmit`, `npx vitest run` (13 passed), `npm run build`, `pint --test` passed.
  M12 Budgets             Complete      `budgets`, `financial_goals`; `PlanningService` (`MoneyDecimal` utilization & goal progress tracking), `/planning` UI, `/api/v1/budgets*`, `/api/v1/financial-goals*`; `php artisan test` (62 passed, 516 assertions), `npx tsc --noEmit`, `npx vitest run` (14 passed), `npm run build`, `pint --test` passed.
  M13 Assistant           Complete      `ai_conversations`, `ai_messages`; `GroundedFinancialContextService`, `FinancialAssistantService` (read-only grounded queries, citations, mutation guardrail, Gemini + deterministic fallback), `/assistant` UI, `/api/v1/ai/conversations*`; `php artisan test` (64 passed, 536 assertions), `npx tsc --noEmit`, `npx vitest run` (15 passed), `npm run build`, `pint --test` passed.
  M14 Production QA       Complete      `accountant:verify-invariants`, `accountant:backup-snapshot` (DB + private `documents` SHA-256 backup/restore), security & unauthenticated rejection audit, `docs/KNOWN-LIMITATIONS.md`; `php artisan test` (66 passed, 559 assertions), `npx tsc --noEmit`, `npx vitest run` (15 passed), `npm run build`, `pint --test` passed.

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
-   2026-12-07 (M9): Completed Matching Engine (`reconciliation_matches`), `DeduplicationService`, `ReconciliationService` (exact evidence deduplication + held ambiguous/fuzzy review queue), `/reconciliation` UI, `/api/v1/reconciliation/*`, and 58 Pest (436 assertions) + 11 Vitest automated tests.
-   2026-12-07 (M10): Completed Historical Migration (`import_batches`, `import_rows`), `CsvImportService` (CSV upload, preview, mapping, validation with visible error rows, idempotent commit, opening balance double-counting guard), `/imports` UI, `/api/v1/imports*`, and 60 Pest (475 assertions) + 12 Vitest automated tests.
-   2026-12-07 (M11): Completed Reports (`FinancialReportService` for ledger-reconciled Dashboard, Income Statement, Balance Sheet, Cash Flow, Net Worth, and Expense Analytics), `/reports` UI, `/api/v1/reports/*`, and 61 Pest (498 assertions) + 13 Vitest automated tests.
-   2026-12-07 (M12): Completed Planning (`budgets`, `financial_goals`), `PlanningService` (budget utilization against posted expenses & financial goal progress), `/planning` UI, `/api/v1/budgets*`, `/api/v1/financial-goals*`, and 62 Pest (516 assertions) + 14 Vitest automated tests.
-   2026-12-07 (M13): Completed Financial Assistant (`ai_conversations`, `ai_messages`), `GroundedFinancialContextService`, `FinancialAssistantService` (read-only queries, citations, mutation guardrail), `/assistant` UI, `/api/v1/ai/conversations*`, and 64 Pest (536 assertions) + 15 Vitest automated tests.
-   2026-12-07 (M14): Completed V1 Release Candidate QA (`accountant:verify-invariants`, `accountant:backup-snapshot` backup/restore with SHA-256 verification, security & retry regression suite, `docs/KNOWN-LIMITATIONS.md`), and 66 Pest (559 assertions) + 15 Vitest automated tests.

Update this file at the end of every milestone. Never mark a milestone
complete based only on generated code; include test commands and
outcomes.

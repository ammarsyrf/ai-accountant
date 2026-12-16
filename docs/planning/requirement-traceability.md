# Requirement Traceability — AI Accountant

| PRD Requirement | Module | Technical Design | Test Scenario | Status |
|---|---|---|---|---|
| FR-AUTH-01..03 | `Identity` | Session auth + throttling + `AuditLogger` | `AuthenticationTest` | Implemented & Tested |
| FR-COA-01..05 | `Accounting` | `ChartOfAccount` + hierarchy | `AccountingPeriodAndAuthTest` | Implemented & Tested |
| FR-FA-01..05 | `Transactions` | `FinancialAccount` + `MoneyDecimal` | `FinancialAccountTest` | Implemented & Tested |
| FR-JRN-01..08 | `Accounting` | `LedgerPostingService` + reversal | `LedgerPostingTest`, `JournalReversalTest` | Implemented & Tested |
| FR-TXN-01..05 | `Transactions` | `TransactionService` + `Transaction::counted()` | `TransactionLifecycleAndPostingTest`, `Phase2DecoupleLedgerTest` | Implemented & Tested |
| FR-EMAIL-01..08 | `Ingestion` | `GmailMessageFetcher`, `IntegrationService` | `Phase1SecurityFixesTest`, `EmailSyncCursorAndIdempotencyTest` | Implemented & Tested (K-01, K-05) |
| FR-AI-01..07 | `AI` | `AiExtractionPipelineService` | `AiExtractionPipelineTest` | Implemented & Tested |
| FR-REC-01..06 | `Reconciliation` | `ReconciliationService` | `DeduplicationAndReconciliationTest` | Implemented & Tested |
| FR-RPT-01..06 | `Reports` | `FinancialReportService` | `FinancialReportsTest` | Implemented & Tested |
| FR-AUD-01..02, FR-BKP-01..04 | `Identity`, `QA` | `AuditLog`, backup/restore | `ProductionReleaseCandidateTest` | Implemented & Tested |

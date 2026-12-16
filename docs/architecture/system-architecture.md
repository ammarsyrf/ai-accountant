# System Architecture — AI Accountant

## 1. Stack & Runtime
- **Backend:** Laravel `^13.0` (PHP `^8.3`, `brick/money ^0.15.2`, `laravel/sanctum ^4.5`, `smalot/pdfparser`).
- **Frontend:** React `^19.3.1`, Inertia.js (`inertiajs/inertia-laravel ^3.8`, `@inertiajs/react ^3.11.0`), TypeScript `^5.9.3`, Tailwind CSS `^4.0.0`, Chart.js `^4.6.3`.
- **Database:** MySQL 8.x (strict mode, `utf8mb4`).
- **Queue & Scheduler:** Laravel Queue (`database` driver untuk local-first Windows), Laravel Scheduler.
- **Testing:** Pest `^5.4` (backend: 87 passed / 755 assertions), Vitest `^4.1.12` (frontend).

## 2. Modular Monolith Structure
Codebase sudah terstruktur sebagai modular monolith di `app/Domains/`:
- `Identity`: autentikasi single-owner, session, Google OAuth, `AuditLogger`.
- `Accounting`: `ChartOfAccount`, `AccountingPeriod`, `JournalEntry`, `JournalLine`, `LedgerPostingService`.
- `Transactions`: `FinancialAccount`, `Category`, `Merchant`, `Transaction`, `TransactionService`.
- `Ingestion`: `GmailMessageFetcher`, `OutlookMessageFetcher`, `EmailRelevanceFilter`, `SourceMessage`, `EmailIngestionService`, template parsers.
- `AI`: `AiExtractionPipelineService`, `ExtractionResult`, `ExtractionItem`, `ExtractionSchemaValidator`, `AiBudgetGuard`.
- `Reconciliation`: `ReconciliationService`, `ReconciliationSession`, `ReconciliationMatch`.
- `Documents`, `Imports`, `Planning`, `Wealth`, `Reports`, `Assistant`.

## 3. Architectural Boundaries
- Controller & frontend React/Inertia tidak boleh berisi logika posting akuntansi.
- `AI` dan `Assistant` tidak boleh mengakses model `Accounting` atau menulis ke ledger secara langsung (diverifikasi oleh `Tests\Arch\DomainBoundariesTest`).
- Semua kalkulasi uang menggunakan `App\Support\Money\MoneyDecimal` (`DECIMAL(20,2)`), tanpa `float`.

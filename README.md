# AI Accountant

Personal Wealth Management and Double-Entry Accounting Platform built as a Laravel modular monolith.

AI Accountant ingests financial evidence from email, invoices, bank statements, e-wallets, and marketplaces, validates normalized transactions deterministically, and records them in a balanced double-entry ledger. Validated transactions and posted journals are the accounting source of truth; raw AI output never writes directly to ledger tables.

## Current Status

- **Active milestone:** `M14 V1 Release Candidate` (Complete; `M0` to `M14` All Complete)
- **Known limitations:** See [docs/KNOWN-LIMITATIONS.md](docs/KNOWN-LIMITATIONS.md)
- **Active routes in M14:** `/login`, `/register`, `/`, `/transactions`, `/accounting`, `/wealth`, `/integrations`, `/ingestion`, `/documents`, `/ai`, `/reconciliation`, `/imports`, `/reports`, `/planning`, `/assistant`, `/settings/profile`, `/api/v1/health`, `/api/v1/auth/*`, `/api/v1/audit-logs*`, `/api/v1/accounting/*`, `/api/v1/financial-accounts*`, `/api/v1/categories`, `/api/v1/transactions*`, `/api/v1/wealth/*`, `/api/v1/integrations/*`, `/api/v1/ingestion/*`, `/api/v1/documents*`, `/api/v1/ai/*`, `/api/v1/reconciliation/*`, `/api/v1/imports*`, `/api/v1/reports/*`, `/api/v1/budgets*`, `/api/v1/financial-goals*`

See [docs/IMPLEMENTATION-STATUS.md](docs/IMPLEMENTATION-STATUS.md) and [docs/ROADMAP.md](docs/ROADMAP.md) for milestone progress and acceptance criteria.

## Core Engineering Principles

- **Scope (V1):** Personal, single-owner, localhost-first, base currency `IDR`, UTC storage with `Asia/Jakarta` display.
- **Exact Money Arithmetic:** `DECIMAL(20,2)` storage and string-safe `Brick\Math` (`App\Support\Money\MoneyDecimal`), never `float`.
- **Ledger Integrity:** Posted journals must balance (`debit == credit`), are immutable, and are corrected only via reversal entries.
- **Idempotency & Isolation:** Background jobs and posting operations use idempotency keys; every resource is owner-scoped and authorized.
- **AI & Security Guardrails:** AI output is untrusted until schema and business validation pass. No bank passwords, PINs, OTPs, or payment execution. Uploaded documents are stored on a private disk (`serve: false`).

## Tech Stack

- **Backend:** Laravel 13 (`laravel/framework ^13.0`), PHP 8.3+ (verified on PHP 8.6.0), `brick/money` / `brick/math`
- **Frontend:** React 19, Inertia.js 3 (`@inertiajs/react`), TypeScript 5.8, Tailwind CSS v4, Vite 7
- **Database:** MySQL 8+ (strict SQL mode, `InnoDB`, `utf8mb4_0900_ai_ci`, UTC session timezone)
- **Queue:** Laravel `database` queue driver for local development
- **Testing & Quality:** Pest 5 (Unit, Feature, Architecture tests), Vitest + Testing Library, Laravel Pint

## Modular Domain Structure

```text
app/
├── Domains/
│   ├── Accounting/      # Chart of accounts, periods, journals, reversals
│   ├── AI/              # AiProvider contract, Gemini adapter, schema validation
│   ├── Assistant/       # Read-only grounded financial query assistant
│   ├── Documents/       # Private document storage, checksum/MIME guard, parsers
│   ├── Identity/        # Auth, owner scoping, policies, audit log
│   ├── Imports/         # Historical CSV/statement import batches & mapping
│   ├── Ingestion/       # Source messages, ingestion events, idempotency
│   ├── Integrations/    # Gmail/Outlook OAuth2 connections, sync cursors
│   ├── Planning/        # Budgets and financial goals
│   ├── Reconciliation/  # Deterministic and candidate evidence matching
│   ├── Reports/         # Ledger-backed financial statements and dashboard queries
│   ├── Transactions/    # Financial accounts, categories, merchants, transactions
│   └── Wealth/          # Assets, liabilities, valuation history, net worth
├── Http/
│   ├── Controllers/     # Thin Web (Inertia) and Api/V1 controllers
│   └── Middleware/      # HandleInertiaRequests, AttachCorrelationId
└── Support/
    ├── Http/            # Standardized ApiResponse envelope
    └── Money/           # MoneyDecimal exact IDR helper
```

## Requirements

- PHP 8.3+ with `bcmath`, `curl`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `sodium`, `zip`
- Composer 2.x
- Node.js 22+ and npm
- MySQL 8.0+ (verified on MySQL 8.4.3 on `127.0.0.1:3307`)

## Local Setup

1. Install backend and frontend dependencies:
   ```bash
   composer install
   npm install
   ```

2. Create `.env` from `.env.example` and generate the application key:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Update database settings in `.env` if your MySQL host/port differs from the default (`127.0.0.1:3307`), then create the application and test databases:
   ```sql
   CREATE DATABASE IF NOT EXISTS ai_accountant CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
   CREATE DATABASE IF NOT EXISTS ai_accountant_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
   ```

4. Run migrations and build frontend assets:
   ```bash
   php artisan migrate
   npm run build
   ```

## Running Locally

Start the full local development stack (Laravel server on `http://localhost:8000`, queue worker, Pail logs, and Vite HMR):

```bash
composer run dev
```

Or run the HTTP server directly against prebuilt assets:

```bash
php artisan serve --port=8000
```

## Testing & Verification

```bash
# Backend unit, feature, and architecture boundary tests (runs against ai_accountant_testing)
php artisan test

# TypeScript type check
npx tsc --noEmit

# Frontend component tests
npx vitest run

# PHP code style check
php vendor/bin/pint --test
```

## Documentation

- [START-HERE.md](START-HERE.md) (Specification Pack overview)
- [docs/PRD.md](docs/PRD.md) (Product requirements and acceptance criteria)
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) (System architecture and data flow)
- [docs/ERD.md](docs/ERD.md) (Entity relationship design)
- [docs/DATABASE.md](docs/DATABASE.md) (Data dictionary, constraints, and migration order)
- [docs/API.md](docs/API.md) (v1 API endpoint contracts)
- [docs/SECURITY.md](docs/SECURITY.md) (Security, privacy, and ledger integrity controls)
- [docs/AI-PIPELINE.md](docs/AI-PIPELINE.md) (Extraction, validation, deduplication, and AI policy)
- [docs/ROADMAP.md](docs/ROADMAP.md) (Sequential milestone roadmap M0 to M14)
- [docs/M0-FOUNDATION.md](docs/M0-FOUNDATION.md) (Verified M0 environment and setup record)
- [docs/DESIGN.md](docs/DESIGN.md) (Baseline UI visual direction and contrast rules)
- [docs/IMPLEMENTATION-STATUS.md](docs/IMPLEMENTATION-STATUS.md) (Live milestone tracker)

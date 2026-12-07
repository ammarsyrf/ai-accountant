# M0 Foundation Record --- AI Accountant

**Date:** 2026-12-07
**Status:** Complete
**Scope:** M0 Foundation only (no M1+ features or tables implemented)

## 1. Verified Local Environment

- **OS / Shell:** Windows (PowerShell 5.1); WSL and Docker not installed.
- **PHP:** `8.6.0` CLI ZTS (FlyEnv `C:\Program Files\FlyEnv-Data\env\php\php.exe`); required extensions enabled (`bcmath`, `curl`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `sodium`, `zip`). Secondary PHP runtimes `8.2.27`–`8.5.12` exist under `C:\laragon\bin\php\`.
- **Composer:** `2.11.3`
- **Node / npm:** Node `v24.22.3`, npm `11.19.1`
- **MySQL:** Laragon MySQL `8.4.3` listening on `127.0.0.1:3307` (`ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`).
  - Application DB: `ai_accountant` (`utf8mb4_0900_ai_ci`)
  - Test DB: `ai_accountant_testing` (`utf8mb4_0900_ai_ci`)
- **Redis:** Laragon Redis `5.0.14.1` listening on `127.0.0.1:6379` (`PONG` verified). Initial queue driver remains `database` per specification; `laravel/horizon` is not supported on native Windows PHP (`ext-pcntl`/`ext-posix` unavailable).

## 2. Installed M0 Dependencies

- **Backend (`composer.json`):** `laravel/framework ^13.0` (`v13.45.0`), `inertiajs/inertia-laravel ^3.8` (`v3.8.0`), `laravel/wayfinder ^0.1.23`, `brick/money ^0.15.2` (`brick/math 1.0.0`), `pestphp/pest ^5.4`, `pestphp/pest-plugin-laravel ^5.0`, `pestphp/pest-plugin-arch ^5.0`, `laravel/pint ^1.27`.
- **Frontend (`package.json`):** `react ^19.3.1`, `react-dom ^19.3.1`, `@inertiajs/react ^3.11.0`, `typescript ^5.8.0`, `vite ^7.0.7`, `@vitejs/plugin-react ^5.0.0`, `laravel-vite-plugin ^2.0.0`, `tailwindcss ^4.0.0`, `@tailwindcss/vite ^4.0.0`, `vitest ^4.0.0`, `@testing-library/react`, `@testing-library/jest-dom ^6.6.0`, `jsdom`.
- **Deferred to later milestones:** `laravel/fortify` & `laravel/sanctum` (M1), `laravel/socialite` & `socialiteproviders/microsoft` (M5), `smalot/pdfparser` & `league/csv` (M7/M10).

## 3. Approved Specification Resolutions

1. **Canonical table list:** Follow the 18-step migration inventory in `docs/DATABASE.md` (includes `sync_cursors`, `merchants`, `accounting_periods`, `ai_usage_logs`, `notifications`, and `audit_logs` omitted from the `docs/ERD.md` Mermaid block).
2. **Transfer modeling:** Support single-aggregate transfers via nullable `destination_financial_account_id` on `transactions` (`Dr destination CoA / Cr source CoA`) plus nullable `linked_transaction_id` for reconciling independent statement legs without double-posting.
3. **Ledger posting idempotency:** Add `idempotency_key VARCHAR(128) UNIQUE` and `accounting_period_id` FK to `journal_entries` (M2).
4. **OAuth callback session boundary:** Serve `/api/v1` OAuth routes with stateful session middleware so OAuth `state` + PKCE verifiers survive redirects to `http://localhost:8000`.

## 4. Configuration & Architecture Guardrails

- **Local URL:** `http://localhost:8000` (consistent origin for Google/Microsoft OAuth callbacks).
- **Timezone & Currency:** Storage timezone `UTC` (`config/app.php`, MySQL session `+00:00`); display timezone `Asia/Jakarta`; base currency `IDR` (`config/accountant.php`).
- **Private Storage:** `documents` disk points to `storage/app/private/documents` with `serve => false` and `throw => true`.
- **Domain Directories (`app/Domains/`):** `Identity`, `Integrations`, `Ingestion`, `Documents`, `Imports`, `AI`, `Transactions`, `Accounting`, `Reconciliation`, `Wealth`, `Planning`, `Reports`, `Assistant`.
- **Money Support (`app/Support/Money/MoneyDecimal.php`):** Exact `DECIMAL(20,2)` arithmetic via `Brick\Math\BigDecimal` (`RoundingMode::HalfUp`), rejecting floats and malformed strings.
- **API Envelope & Correlation ID:** `App\Support\Http\ApiResponse` + `App\Http\Middleware\AttachCorrelationId` (`X-Correlation-Id`).
- **Architecture Tests (`tests/Arch/DomainBoundariesTest.php`):** Enforces that `App\Domains\AI` and `App\Domains\Assistant` never depend directly on `App\Domains\Accounting\Models` or `Illuminate\Support\Facades\DB`.

# Known Limitations and V1 Release Notes

**Milestone:** M14 (V1 Release Candidate)
**Date:** 2026-12-07

## 1. Environment and Queue Driver

- **Windows Local Queue Driver:** Local development uses Laravel's `database` queue driver (`php artisan queue:work`) instead of `laravel/horizon`, because `ext-pcntl` and `ext-posix` are unavailable on native Windows PHP.
- **Image OCR Binary:** Live OCR on receipt/invoice images requires `tesseract` installed in `PATH` (or configured via `TESSERACT_BIN`). When unavailable, `ImageOcrExtractor` records `ocr_unavailable` cleanly without crashing.

## 2. External Credentials Required for Live Sync & AI

- **Gmail / Outlook OAuth 2.0:** Live mailbox sync requires valid `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` / `GOOGLE_REDIRECT_URI` and `MICROSOFT_CLIENT_ID` / `MICROSOFT_CLIENT_SECRET` / `MICROSOFT_REDIRECT_URI` values in `.env`. Automated tests verify OAuth state, PKCE, token encryption/refresh, and cursor sync against mocked HTTP responses.
- **Gemini AI Extraction & Assistant:** Live AI extraction requires `AI_ENABLED=true` and `GEMINI_API_KEY` in `.env` (default `AI_ENABLED=false`). When disabled or rate-limited, the deterministic parser fallback and grounded assistant remain operational.

## 3. Scope Boundaries (V1)

- **Single-Owner Personal Scope:** V1 is designed for a single owner (`ACCOUNTANT_ALLOW_REGISTRATION` closes after first owner setup), with base currency `IDR`, UTC database timestamps, and `Asia/Jakarta` UI display.
- **Budgets & Expense Analytics Basis:** Budget utilization and expense analytics include confirmed and posted transactions; candidates are excluded. Accounting reports and liquid net worth use posted journals, so they may differ until confirmed transactions are posted.
- **Backup & Restore:** `php artisan accountant:backup-snapshot <dir>` exports and restores application tables and private `documents` disk files with SHA-256 verification. For large production datasets, pair this with native `mysqldump` and encrypted off-host storage.

## 4. Security Review Summary

- **Auth & IDOR Protection:** All `/api/v1/*` and workspace routes require authentication (except `/login`, `/register`, `/api/v1/health`, and OAuth callbacks with strict state/PKCE checks) and enforce owner-scoped authorization policies (`403` on cross-owner access).
- **Secrets & Storage:** OAuth tokens are encrypted at rest via `EncryptedCredential` and hidden from API/Inertia responses. Uploaded documents are validated by extension, MIME type, magic-byte signature, size limit (10 MB), and SHA-256 checksum on the private `documents` disk (`serve: false`).
- **Ledger Integrity:** Posted journals require balanced `DECIMAL(20,2)` debit/credit totals (`MoneyDecimal`), are immutable, use idempotency keys under retries, and are verified via `php artisan accountant:verify-invariants`.

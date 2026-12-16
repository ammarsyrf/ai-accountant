# Integration Design — AI Accountant

## 1. Gmail & Outlook
- **Gmail:** OAuth 2.0 (`gmail.readonly`), query dibatasi `from:(...)` dari `config('ingestion.provider_domains')` dan `newer_than:30d` / `after:<timestamp>`, fetch `format=full`, simpan body terenkripsi.
- **Outlook:** Microsoft Graph OAuth 2.0 (`OutlookMessageFetcher`), isolasi kegagalan per akun.
- **Token lifecycle:** `refresh_token_encrypted` dipertahankan saat re-auth mengirim `null`, dan di-revoke saat `disconnect()`.

## 2. AI Extraction (Gemini)
- Melalui `AiExtractionPipelineService` dengan `redactSecrets()`, `ExtractionSchemaValidator`, `AiBudgetGuard`, dan fallback deterministik.
- AI hanya menghasilkan kandidat terstruktur; tidak pernah menulis langsung ke ledger.

## 3. Scheduler & Queue
- Localhost Windows: queue driver `database`, scheduler `accountant:sync-emails` tiap 10 menit.
- Semua job idempoten dan retry-safe.

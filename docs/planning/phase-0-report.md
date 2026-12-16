# Phase 0 Report — Project Discovery

## 1. Repository Condition & Stack
- **Stack:** Laravel `^13.0`, PHP `^8.3`, React `^19.3.1`, Inertia.js (`^3.8` / `^3.11.0`), TypeScript `^5.9.3`, Tailwind CSS `^4.0.0`, MySQL 8.x, Queue `database`.
- **Test Baseline:** `87 passed (755 assertions)` pada `php artisan test`.

## 2. Findings Summary
- **Critical (Terselesaikan di Fase 1):**
  - K-01: Filter pengirim Gmail & `EmailRelevanceFilter` ketat domain.
  - K-02: Enkripsi kolom sensitif (`subject`, `snippet`, `extracted_json`, `raw_item_json`, `extracted_text`).
  - K-04: Cascade FK untuk hard delete user.
  - K-05: Proteksi `refresh_token` & revoke saat disconnect.
- **High (Fase 2 Selesai / Fase 3–4 Berikutnya):**
  - Decouple MVP dari ledger akuntansi (selesai di Fase 2).
  - `sender_registry` + `last_history_id` + scheduler 10 menit (Fase 3).
  - Template parser (`OcbcCardAlertParser`, `GojekReceiptParser`, `ParserPipeline`) + adapter `LlmExtractor` (Fase 4).
- **Medium / Low:** Menu non-MVP disembunyikan dari navigasi (`Wealth`, `Documents`, `Budgets & goals`) tanpa menghapus kode.

# Implementation Roadmap — AI Accountant

Mengikuti alur brownfield di [PHASES.md](file:///c:/laravel10/ai-accountant/docs/PHASES.md):
- **Fase 0:** Audit & Discovery — **Selesai**.
- **Fase 1:** Perbaikan Keamanan & Fondasi Data (K-01, K-02, K-04, K-05) — **Selesai**.
- **Fase 2:** Decouple MVP dari Ledger Akuntansi & Sembunyikan Menu Non-MVP — **Selesai**.
- **Fase 3:** `sender_registry` & Sinkronisasi Gmail (`last_history_id`, scheduler 10 menit) — **Berikutnya**.
- **Fase 4:** Parser Template (`OcbcCardAlertParser`, `GojekReceiptParser`, `ParserPipeline`) & Adapter `LlmExtractor`.
- **Fase 5:** Kategorisasi (`user_rules`) & Dashboard.
- **Fase 6:** Tagihan Rutin, Kurs (`fx_rates`), Rekap Mingguan.
- **Fase 7:** Fallback LLM, Kontrol Data (Hapus Akun UI, Ekspor CSV), Hardening.

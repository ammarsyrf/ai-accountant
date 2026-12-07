# AI Accountant --- Specification Pack v1.0

Dokumen engineering untuk membangun Personal Wealth Management &
Automated Accounting Platform.

## Keputusan produk

-   Scope: Personal, single-owner pada V1
-   Base currency: IDR
-   Deployment awal: Localhost (Windows-friendly)
-   Accounting: Double-entry + wealth management
-   History: Import transaksi dan opening balances
-   Email: Multiple Gmail + Outlook accounts
-   Financial sources: Email, invoice, bank statement, e-wallet,
    marketplace
-   AI: Gemini melalui provider abstraction
-   Backend: Laravel modular monolith
-   Frontend: React + Inertia + TypeScript
-   Database: MySQL 8+
-   Queue: Database queue pada awal development; Redis + Horizon bila
    tersedia

## Isi paket

-   PRD.md --- kebutuhan produk dan acceptance criteria
-   ARCHITECTURE.md --- arsitektur aplikasi dan alur data
-   ERD.md --- relasi entitas
-   DATABASE.md --- data dictionary, constraints, migration plan
-   API.md --- kontrak endpoint
-   SECURITY.md --- kontrol keamanan dan privasi
-   AI-PIPELINE.md --- ekstraksi, validasi, deduplikasi, AI policy
-   ROADMAP.md --- milestone development
-   IMPLEMENTATION-STATUS.md --- status awal proyek
-   MASTER-PROMPT.md --- instruksi awal untuk Antigravity

## Cara menggunakan

1.  Extract ZIP ke root repository `ai-accountant`.
2.  Pastikan folder `docs/` berada di root project.
3.  Baca `PRD.md`, `ARCHITECTURE.md`, `ERD.md`, dan `SECURITY.md`.
4.  Jalankan instruksi dalam `MASTER-PROMPT.md` di Antigravity.
5.  Minta agent mengerjakan M0 saja, lalu review sebelum lanjut.

## Prinsip sumber kebenaran

AI/email/invoice/import adalah sumber bukti dan input. Catatan transaksi
yang tervalidasi dan posted journal adalah sumber kebenaran akuntansi.
Jangan menghitung laporan langsung dari output AI.

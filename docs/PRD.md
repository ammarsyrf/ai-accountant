# Product Requirements Document --- AI Accountant

**Version:** 1.0 \| **Status:** Approved baseline \| **Currency:** IDR
\| **Deployment:** Localhost

## 1. Product vision

AI Accountant adalah aplikasi personal finance dan wealth management
yang mengumpulkan data keuangan dari email, invoice, bank statements,
e-wallet, dan marketplace; menormalkan data; memprosesnya dengan AI;
lalu menyimpan transaksi tervalidasi ke sistem double-entry accounting.

## 2. Goals

1.  Mengurangi pencatatan manual.
2.  Menggabungkan beberapa sumber keuangan ke satu tempat.
3.  Menghindari transaksi ganda.
4.  Melacak aset, kewajiban, dan net worth.
5.  Menyediakan laporan yang dapat ditelusuri ke bukti sumber.
6.  Menggunakan AI untuk ekstraksi dan penjelasan, bukan untuk
    menentukan kebenaran saldo.

## 3. Non-goals V1

-   Melakukan transfer atau pembayaran.
-   Menyimpan kredensial login bank, PIN, atau OTP.
-   Trading atau eksekusi investasi.
-   Tax filing.
-   Scraping bank menggunakan username/password.
-   Multi-user household collaboration.
-   Native mobile application.

## 4. Users

Single personal owner untuk V1. Seluruh tabel milik pengguna tetap
memiliki `user_id` atau ownership yang dapat diturunkan secara tegas
dari parent.

## 5. Functional requirements

### FR-01 Identity

-   Login/logout, profile, session security, authorization.
-   Semua resource harus di-scope ke pemilik data.

### FR-02 Integrations

-   Hubungkan beberapa akun Gmail dan Outlook.
-   OAuth 2.0; token dienkripsi saat disimpan.
-   Simpan provider account ID, scopes, status, sync cursor, dan riwayat
    sync.
-   Disconnect/revoke per koneksi tanpa mengganggu koneksi lain.

### FR-03 Email ingestion

-   Filter berdasarkan sender, subject, keyword, dan pola provider.
-   Simpan metadata email yang relevan.
-   Ambil attachment yang dibutuhkan.
-   Sinkronisasi incremental dan dapat dilanjutkan setelah gagal.
-   Jangan menganggap semua email sebagai transaksi atau bukti
    pembayaran.

### FR-04 Documents

-   Upload/ingest PDF, gambar, CSV, dan statement.
-   Private storage, checksum, MIME validation, file size limit.
-   OCR/PDF extraction dan hasil ekstraksi tersimpan untuk audit.

### FR-05 AI extraction

Field bila tersedia: tanggal, nominal, currency, merchant, deskripsi,
reference, invoice number, payment status, payment method, tax, fee,
transaction type, suggested category. - Output harus mengikuti schema. -
Nilai tidak diketahui harus `null`, bukan ditebak. - Validasi
deterministik sebelum posting.

### FR-06 Transactions

-   Income, expense, transfer, refund, fee, adjustment, asset purchase,
    liability payment, investment.
-   Amount positif; arah ditentukan `transaction_type`.
-   Setiap transaksi dapat ditelusuri ke satu atau lebih sumber.
-   Koreksi transaksi posted dilakukan dengan reversal, bukan overwrite.

### FR-07 Accounting

-   Chart of accounts, accounting periods, journal entries, journal
    lines.
-   Debit = credit untuk setiap posted journal.
-   Posted journals immutable.
-   Posting dilakukan dalam database transaction.

### FR-08 Wealth

-   Kelola cash, bank, e-wallet, savings, investments, property,
    vehicle, electronics, receivables, liabilities.
-   Histori valuasi aset dan snapshot kewajiban.
-   Net worth = total assets - total liabilities.
-   Hindari menghitung financial account dan asset representation yang
    sama dua kali.

### FR-09 Historical import

-   CSV import wajib untuk V1; PDF statement bila parser mendukung
    formatnya.
-   Import batch, column mapping, preview, validation, duplicate check,
    commit, error report.
-   Opening balance harus memiliki tanggal efektif.
-   Jangan mengimpor saldo akhir sebagai opening balance sekaligus
    mengimpor transaksi yang sudah membentuk saldo tersebut.

### FR-10 Reconciliation

-   Cocokkan invoice/order/email dengan bank/e-wallet transaction.
-   Dukung exact reference matching dan candidate matching.
-   Auto-match hanya bila aturan deterministik dan threshold terpenuhi.
-   Ambiguous match masuk exception queue.

### FR-11 Budgets and goals

-   Budget bulanan/kategori, spending progress, savings goals, alerts.

### FR-12 Reports

-   Dashboard, income/expense, cash flow, balance sheet, net worth,
    assets/liabilities, trends.
-   Angka laporan berasal dari ledger dan snapshot valuasi yang sah.

### FR-13 AI assistant

-   Jawab pertanyaan menggunakan query/service layer read-only.
-   Sertakan periode, basis perhitungan, dan sumber/record references.
-   Jangan mengarang data atau melakukan financial write.

## 6. Automation policy

Full-auto berarti sistem memproses otomatis data yang lolos validasi.
Bukan berarti semua hasil AI langsung diposting. - Valid + unambiguous:
boleh auto-confirm/post sesuai policy. - Invoice belum dibayar: catat
sebagai bill/obligation, bukan cash expense. - Ambiguous
date/amount/currency: exception. - Duplicate: suppress dan link ke
record existing. - Bank statement: diprioritaskan sebagai bukti cash
movement. - No automated payments or transfers.

## 7. Non-functional requirements

-   Idempotent jobs.
-   Queue-based external calls.
-   Retry with backoff.
-   Structured logs, correlation IDs.
-   Paginated queries and indexes.
-   Backup/restore.
-   Private document storage.
-   Secrets outside source control.
-   Tests for ledger invariants and ownership isolation.

## 8. Definition of done

-   Multiple Gmail/Outlook accounts connect independently.
-   Email sync can resume and does not duplicate.
-   CSV history import supports preview and validation.
-   Invoice/receipt extraction produces structured candidates.
-   Ledger posting is balanced and immutable.
-   Asset/liability and net worth reports reconcile.
-   AI answers are grounded in stored records.
-   Backup restore and security tests pass.

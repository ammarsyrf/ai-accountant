# AI ACCOUNTANT
## Product Requirements Document & Technical Implementation Specification

**Versi:** 2.0  
**Status:** Revised baseline — siap untuk technical review dan phased implementation  
**Tanggal:** 15 Desember 2026  
**Produk:** AI Accountant — Personal Finance & Wealth Management  
**Deployment V1:** Localhost / local environment pada Windows  
**Bahasa UI:** Bahasa Indonesia  
**Mata uang utama:** IDR  
**Timezone:** Asia/Jakarta

---

# 0. Kontrol Dokumen

## 0.1 Tujuan Dokumen

Dokumen ini menjadi sumber kebenaran produk dan implementasi AI Accountant. Dokumen digunakan oleh product owner, developer, QA, dan AI coding agent. Implementasi harus mengikuti requirement, business rule, data model, security control, serta acceptance criteria di sini.

Dokumen ini menggantikan asumsi template finance perusahaan yang tidak sesuai. V1 adalah aplikasi pengelolaan keuangan pribadi untuk satu pemilik, bukan ERP, bukan aplikasi akuntansi perusahaan, dan bukan SaaS multi-tenant.

## 0.2 Status Keputusan

| Area | Keputusan |
|---|---|
| Produk | AI Accountant — Personal Finance & Wealth Management |
| Pengguna | Satu pemilik akun (single-owner) |
| Deployment awal | Localhost pada Windows |
| Backend | Laravel |
| Frontend | React + Inertia.js + TypeScript |
| Database | MySQL |
| UI | Modern, premium, minimal, fintech-oriented |
| AI | Gemini API melalui provider abstraction |
| Accounting basis | Accrual |
| Bookkeeping | Double-entry |
| Base currency | IDR |
| Timezone | Asia/Jakarta |
| Email sources | Gmail dan Outlook, multiple accounts |
| Import | Invoice, receipt, bank statement, e-wallet, marketplace, CSV/XLSX/PDF sesuai parser |
| Historical data | Didukung melalui import batch dan mapping |
| Automation | Otomatis untuk data valid sesuai policy; ambiguous masuk review queue |
| Monetization | Tidak ada pada V1 |
| Multi-user / tenant | Tidak termasuk V1 |
| Tax filing / e-Faktur | Tidak termasuk V1 |

## 0.3 Prinsip Interpretasi

- Keputusan yang sudah ditetapkan di atas tidak boleh diubah oleh AI coding agent.
- Open decision harus ditandai dan tidak boleh diisi dengan tebakan.
- Jika implementasi menemukan konflik antara dokumen, financial integrity rules pada Bab 5 memiliki prioritas tertinggi.
- Tidak boleh mengklaim integrasi bank/API tersedia tanpa verifikasi provider dan akses akun yang nyata.
- Localhost adalah target deployment V1. Jangan memaksakan public domain, HTTPS production, atau SaaS hosting sebagai syarat selesai.

---

# 1. Ringkasan Produk & Strategi

## 1.1 Ringkasan Eksekutif

AI Accountant adalah aplikasi personal finance dan wealth management yang mengumpulkan data keuangan dari berbagai sumber, membantu mengekstrak dan mengklasifikasikan transaksi menggunakan AI, mencatat transaksi melalui pembukuan double-entry, melakukan rekonsiliasi, dan menyajikan kondisi keuangan pribadi secara menyeluruh.

Sumber data yang dituju meliputi beberapa akun Gmail dan Outlook, dokumen invoice/receipt, rekening bank, e-wallet, marketplace, serta file historis yang diimpor pengguna.

Produk membantu pemilik memahami:
- Berapa saldo dan pergerakan setiap akun keuangan.
- Berapa pemasukan dan pengeluaran dalam suatu periode.
- Tagihan, piutang, dan kewajiban yang belum diselesaikan.
- Nilai aset, liabilitas, dan net worth.
- Anggaran dibanding realisasi.
- Transaksi yang belum cocok dengan statement.
- Data yang berhasil diproses otomatis dan data yang membutuhkan review.

AI bertindak sebagai asisten ekstraksi dan klasifikasi, bukan sebagai sumber kebenaran ledger. Seluruh transaksi yang diposting harus lolos validasi deterministik sistem.

## 1.2 Problem Statement

Data keuangan pribadi tersebar di rekening, e-wallet, marketplace, email, dan dokumen. Pemilik harus mengumpulkan bukti transaksi secara manual, mengidentifikasi transaksi, mengategorikan pemasukan/pengeluaran, memantau tagihan, dan membuat rekap.

Hal tersebut menyebabkan transaksi terlewat, duplikasi, klasifikasi yang tidak konsisten, kesulitan rekonsiliasi, serta kurangnya gambaran aset, utang, dan kekayaan bersih.

## 1.3 Visi

Menjadi pusat kendali keuangan pribadi yang akurat, dapat diaudit, dan semakin otomatis tanpa mengorbankan integritas data.

## 1.4 Target Pengguna

V1 hanya memiliki satu pemilik akun. Profil penggunaan yang didukung:
- Individu dengan beberapa rekening bank dan e-wallet.
- Karyawan atau profesional dengan berbagai sumber pendapatan.
- Freelancer dengan pendapatan dari banyak klien/platform.
- Pengguna marketplace dan pembayaran digital yang aktif.
- Individu yang ingin mengelola aset, utang, anggaran, dan net worth.

Persona tersebut adalah variasi kebutuhan pemilik, bukan role aplikasi yang berbeda.

## 1.5 Tujuan dan KPI

| ID | Tujuan | Indikator |
|---|---|---|
| OBJ-01 | Mengurangi input transaksi manual | Persentase transaksi yang berhasil di-ingest otomatis |
| OBJ-02 | Menjaga ledger akurat | 100% posted journal balance |
| OBJ-03 | Mencegah duplikasi | Tidak ada duplicate posting untuk source event yang sama |
| OBJ-04 | Mempercepat rekonsiliasi | Persentase statement lines yang berhasil dicocokkan |
| OBJ-05 | Menyajikan kondisi keuangan | Saldo, laporan, aset, liabilitas, dan net worth dapat ditelusuri |
| OBJ-06 | Menjaga kepercayaan pada AI | Setiap hasil AI memiliki provenance, validation result, dan status review |

Target numerik operasional ditetapkan setelah baseline penggunaan dan dataset uji tersedia. Jangan mengarang KPI adopsi banyak pengguna karena V1 single-owner.

## 1.6 Non-goals V1

- SaaS, freemium, subscription, billing, dan tenant management.
- Akuntansi perusahaan, cabang, departemen, payroll, vendor procurement, atau approval hierarkis.
- Eksekusi transfer bank, pembayaran tagihan, atau transaksi finansial otomatis.
- Menyimpan kredensial login bank, PIN, OTP, CVV, atau melakukan screen scraping bank yang melanggar ketentuan provider.
- Tax filing, PPN, PPh, e-Faktur, dan tax compliance engine.
- Native Android/iOS app.
- Multi-currency accounting penuh. Foreign currency boleh disimpan sebagai data sumber hanya jika desain kurs dan valuasi sudah disetujui; default V1 IDR.
- AI membuat atau mengubah posted journal tanpa validasi sistem.
- Integrasi bank real-time yang belum memiliki API resmi dan akses yang sah.

---

# 2. Ruang Lingkup & Prioritas

## 2.1 Prinsip Prioritas

Fitur tidak otomatis menjadi MVP hanya karena tercantum dalam daftar awal. Implementasi dilakukan berurutan berdasarkan ketergantungan dan risiko integritas keuangan.

## 2.2 MVP Core — wajib untuk rilis internal pertama

1. Authentication single-owner dan pengaturan aplikasi.
2. Chart of Accounts (COA) personal.
3. Financial accounts: rekening bank, e-wallet, cash, kartu kredit, dan akun keuangan lain.
4. Manual transaction entry.
5. Double-entry journal engine.
6. Income & expense categorization.
7. Source document attachment dan source traceability.
8. Transaction inbox / ingestion staging.
9. Duplicate detection dan idempotency.
10. Review queue untuk transaksi ambiguous.
11. CSV/XLSX statement import dengan mapping.
12. Basic bank reconciliation.
13. Dashboard saldo, cashflow, income, expense.
14. P&L dan Balance Sheet.
15. Audit trail.
16. Backup dan restore lokal.

## 2.3 MVP Automation — setelah core ledger stabil

1. Gmail integration (multiple accounts).
2. Outlook integration (multiple accounts).
3. Email/document ingestion polling.
4. Attachment extraction untuk PDF dan image.
5. Gemini extraction/classification adapter.
6. Auto-categorization dengan confidence policy.
7. Auto-posting hanya untuk transaksi yang memenuhi seluruh rule dan policy.
8. Retry, failure handling, connection status, dan sync history.

## 2.4 V1 Extended — setelah MVP Automation

1. Accounts Payable dan Accounts Receivable.
2. Invoice/bill lifecycle dan partial payment.
3. Budgeting.
4. Asset register dan liability register.
5. Net worth snapshots.
6. Marketplace/e-wallet statement import templates.
7. PDF export dan report print layout.
8. Advanced reconciliation matching.

## 2.5 Future / Backlog

- Integrasi bank resmi jika provider dan akses tersedia.
- Integrasi langsung marketplace/e-wallet melalui API resmi.
- Multi-currency accounting.
- Forecasting dan scenario planning.
- Recurring transaction rules.
- Tax report helper setelah scope pajak disepakati.
- Multi-user dengan permission terpisah.
- Hosted deployment / remote access.
- Mobile application.

## 2.6 Definisi Selesai MVP Core

MVP Core dinyatakan selesai jika pemilik dapat:
- Membuat financial account dan COA.
- Mencatat transaksi manual atau mengimpor statement.
- Menghasilkan jurnal double-entry yang balance.
- Mencegah source yang sama diposting dua kali.
- Merekonsiliasi statement dengan ledger.
- Melihat laporan dan drill-down ke jurnal sumber.
- Memulihkan database dari backup yang diuji.

Integrasi email dan AI tidak boleh menghambat penyelesaian ledger core.

---

# 3. Pengguna, Akses, dan User Journey

## 3.1 Actor V1

| Actor | Deskripsi |
|---|---|
| Owner | Satu-satunya pengguna manusia yang login dan mengelola aplikasi |
| System Scheduler | Menjalankan polling email, import jobs, retry, dan maintenance |
| AI Provider | Layanan eksternal untuk ekstraksi/klasifikasi; tidak memiliki akses langsung ke database |
| Integration Provider | Gmail/Outlook atau sumber data lain melalui konektor resmi |

Tidak ada role Finance Admin, Accountant, Cashier, Auditor, Director, atau Approver pada V1.

## 3.2 Authorization

- Owner memiliki akses penuh melalui autentikasi.
- Scheduler hanya menjalankan job yang telah didefinisikan; tidak dapat login sebagai Owner.
- AI Provider hanya menerima payload minimum melalui adapter service dan mengembalikan structured output.
- Setiap endpoint tetap memerlukan authentication dan authorization.
- Siapkan permission boundary di service layer agar kelak multi-user dapat ditambahkan, tetapi jangan membangun tenant/RBAC kompleks pada V1.

## 3.3 User Journey Utama

### A. Setup awal
Login → konfigurasi timezone/currency → setup COA → buat rekening/e-wallet/cash → masukkan opening balances → validasi opening balance → dashboard.

### B. Input manual
Buat transaksi → pilih jenis transaksi → isi tanggal, nominal, akun, kategori, catatan, bukti → validasi → preview journal impact → simpan/post → audit trail.

### C. Import statement
Pilih financial account → upload CSV/XLSX → pilih template/mapping kolom → preview data → validasi format → duplicate check → import staging → review exceptions → konfirmasi posting → reconciliation.

### D. Email automation
Hubungkan Gmail/Outlook → pilih mailbox/folder/scope → polling mengambil metadata/email yang relevan → attachment disimpan aman → parser/AI mengekstrak kandidat transaksi → schema validation → business validation → duplicate detection → confidence policy → auto-post atau review queue.

### E. Reconciliation
Pilih akun dan periode → import statement → sistem mencocokkan transaksi berdasarkan amount/date/reference → tampilkan exact/possible/unmatched → owner konfirmasi → status rekonsiliasi diperbarui → audit event.

### F. Review AI
Buka review queue → lihat source dan attachment → lihat extracted fields dan confidence → edit/confirm/reject/mark duplicate → preview accounting impact → post bila valid.

---

# 4. Domain Model & Terminologi

## 4.1 Pemisahan Entitas Penting

**Financial Account** adalah rekening/sumber uang milik pengguna, misalnya BCA, GoPay, cash wallet, atau kartu kredit.

**Chart of Account** adalah akun akuntansi untuk klasifikasi debit/kredit, misalnya Cash, Bank, Expense: Food, Income: Salary, Credit Card Liability.

Financial Account dapat dipetakan ke satu COA control account. Jangan menyamakan keduanya.

## 4.2 Tipe Financial Account

- `bank`
- `ewallet`
- `cash`
- `credit_card`
- `investment`
- `loan`
- `other`

Tipe tersebut adalah klasifikasi sumber/saldo, bukan otomatis menentukan apakah transaksi merupakan income atau expense.

## 4.3 Tipe COA

- `asset`
- `liability`
- `equity`
- `income`
- `expense`

Setiap COA memiliki code, name, type, normal_balance, parent account opsional, status aktif/nonaktif, dan flag system-managed.

## 4.4 Status Transaksi dan Jurnal

Transaction staging:
- `received`
- `parsed`
- `needs_review`
- `validated`
- `posted`
- `ignored`
- `failed`

Journal:
- `draft`
- `posted`
- `reversed`

Reconciliation:
- `draft`
- `in_progress`
- `completed`
- `closed`

Status harus berubah melalui domain action/service, bukan update bebas dari frontend.

---

# 5. Financial Integrity & Accounting Rules

Bab ini adalah aturan kritis yang wajib diterapkan pada domain service dan database.

## 5.1 Nominal dan Presisi

- Gunakan `DECIMAL(20,2)` untuk nominal IDR atau tipe presisi setara.
- Dilarang menggunakan float/double untuk kalkulasi uang.
- Semua perhitungan dilakukan dengan decimal-safe library / BCMath atau operasi decimal database yang terkontrol.
- Simpan currency code pada transaksi/jurnal meskipun V1 default IDR.
- Pembulatan harus eksplisit dan konsisten.

## 5.2 Double-entry

- Setiap posted journal minimal memiliki dua journal lines.
- Total debit harus sama dengan total credit.
- Debit dan credit tidak boleh keduanya positif pada baris yang sama.
- Nominal baris harus lebih besar dari nol.
- COA harus aktif dan boleh diposting.
- Posting dilakukan dalam satu database transaction.
- Jika salah satu langkah gagal, seluruh posting rollback.
- Validasi balance dilakukan di service layer dan test; jangan hanya mengandalkan UI.

## 5.3 Immutable Ledger

- Posted journal tidak dapat diedit atau dihapus.
- Koreksi dilakukan melalui reversal journal yang merujuk journal asli.
- Journal baru dapat dibuat sebagai koreksi setelah reversal sesuai kebutuhan.
- Draft boleh diedit selama belum posted.
- Periode yang ditutup tidak menerima posting baru kecuali owner membuka kembali melalui explicit action dan audit log.

## 5.4 Klasifikasi Peristiwa Finansial

- Income meningkatkan income dan asset/cash atau receivable.
- Expense meningkatkan expense dan mengurangi asset/cash atau meningkatkan payable.
- Transfer antar financial account milik sendiri bukan income/expense.
- Pembelian aset bukan otomatis expense penuh; debit asset account dan credit cash/payable sesuai klasifikasi.
- Penarikan tunai dari bank ke cash adalah transfer antar aset.
- Pembayaran kartu kredit mengurangi liability kartu kredit dan asset bank; bukan expense baru jika expense sudah dicatat saat transaksi kartu.
- Pembayaran utang mengurangi liability dan cash; tidak boleh membuat expense kedua.
- Penerimaan pelunasan piutang mengurangi receivable dan meningkatkan cash; bukan income baru jika income telah diakui saat accrual.
- Refund harus merujuk transaksi asal atau dicatat sebagai reversal/contra transaction sesuai rule.
- Fee admin/bunga harus dipisahkan dari pokok pembayaran jika sumber data memungkinkan.
- Opening balance dicatat melalui opening balance journal terhadap opening equity, bukan dimasukkan sebagai income.

## 5.5 Accrual Basis

- Pendapatan diakui saat hak atas pendapatan timbul, bukan semata-mata saat uang masuk.
- Beban diakui saat kewajiban/beban timbul, bukan semata-mata saat uang keluar.
- Cash basis view dapat disajikan sebagai laporan tambahan, tetapi ledger utama tetap accrual.
- Invoice bukan bukti pembayaran.
- Bill/invoice, payment, dan journal adalah entitas berbeda yang saling terhubung.

## 5.6 Idempotency dan Duplicate Detection

- Setiap ingestion source event memiliki stable source identity bila disediakan provider.
- Simpan `source_type`, `source_account_id`, `external_id`, `source_hash`, dan ingestion metadata.
- Terapkan unique constraint yang sesuai pada source identity.
- Idempotency key wajib untuk operasi import/posting yang dapat diulang.
- Duplicate detection fuzzy (tanggal, nominal, deskripsi, akun) hanya menghasilkan kandidat duplicate, bukan auto-delete.
- Jangan menggabungkan dua transaksi hanya karena nominalnya sama.

## 5.7 Reconciliation

- Statement line dan ledger transaction adalah record berbeda.
- Exact match dapat disarankan berdasarkan account, amount, date window, reference, dan direction.
- Fuzzy match harus ditampilkan sebagai suggestion dan memerlukan konfirmasi bila ambigu.
- Satu ledger transaction tidak boleh dipasangkan ke beberapa statement lines kecuali split/aggregate matching secara eksplisit didukung.
- Reconciliation completion harus menyimpan statement closing balance, ledger balance, difference, matched/unmatched count, dan timestamp.
- Selisih tidak boleh disembunyikan dengan adjustment otomatis.

## 5.8 AI Guardrails

- AI tidak pernah mendapat akses SQL/database langsung.
- AI hanya menghasilkan structured candidate data sesuai JSON schema.
- Semua output divalidasi tipe, rentang, tanggal, currency, source, dan business rule.
- AI tidak boleh menentukan bahwa transaksi sudah dibayar hanya dari invoice.
- AI tidak boleh menebak financial account jika tidak ada bukti yang cukup.
- AI confidence score adalah sinyal, bukan jaminan kebenaran.
- Auto-post hanya diperbolehkan jika semua mandatory fields valid, duplicate check bersih, mapping akun deterministic, policy threshold terpenuhi, dan tidak ada ambiguity.
- Jika ada keraguan, masuk `needs_review`.
- Prompt, model identifier, schema version, request metadata yang aman, dan hasil ekstraksi disimpan untuk audit; jangan menyimpan secret atau data yang tidak diperlukan.
- Provider/model gagal tidak boleh menyebabkan transaksi hilang atau posted sebagian.

## 5.9 Auditability

Setiap operasi sensitif mencatat actor (owner/system), action, entity type/id, timestamp, correlation id, before/after yang relevan, source reference, dan outcome. Jangan menyimpan access token, password, OTP, atau full sensitive payload dalam audit log.

---

# 6. Functional Requirements

## 6.1 Authentication & Settings

**FR-AUTH-01:** Owner dapat login/logout dengan session aman.  
**FR-AUTH-02:** Session diregenerasi setelah login dan invalidated saat logout.  
**FR-AUTH-03:** Login memiliki throttling dan error message yang tidak membocorkan apakah email terdaftar.  
**FR-SET-01:** Owner dapat mengatur base currency, timezone, date format, locale, dan preferensi dashboard.  
**FR-SET-02:** Secret integration disimpan terenkripsi dan tidak pernah dikembalikan ke frontend setelah disimpan.

Acceptance:
- Request tanpa session ditolak.
- Session lama tidak berlaku setelah logout.
- Secret tidak muncul pada HTML, JSON response, audit log, atau application log.

## 6.2 Chart of Accounts

**FR-COA-01:** Owner dapat membuat, melihat, mengubah, dan menonaktifkan COA.  
**FR-COA-02:** COA memiliki code unik, name, type, normal balance, parent, description, dan system flag.  
**FR-COA-03:** COA yang telah digunakan pada posted journal tidak dapat dihapus.  
**FR-COA-04:** Sistem menyediakan default personal COA yang dapat disesuaikan.  
**FR-COA-05:** Parent/child account tidak boleh membentuk circular hierarchy.

Acceptance:
- COA code duplicate ditolak.
- COA yang direferensikan posted journal hanya dapat dinonaktifkan jika tidak melanggar rule.
- Laporan mengelompokkan saldo sesuai COA type.

## 6.3 Financial Accounts

**FR-FA-01:** Owner dapat membuat rekening bank, e-wallet, cash, kartu kredit, investasi, pinjaman, dan akun keuangan lain.  
**FR-FA-02:** Financial account menyimpan nama, provider, tipe, identifier masked opsional, currency, COA mapping, opening date, dan status.  
**FR-FA-03:** Financial account dapat memiliki opening balance dengan tanggal efektif.  
**FR-FA-04:** Financial account dapat dinonaktifkan tanpa menghapus histori.  
**FR-FA-05:** Saldo diturunkan dari ledger; jangan menyimpan saldo yang dapat diedit manual sebagai sumber kebenaran.

Acceptance:
- Opening balance menghasilkan balanced journal.
- Saldo account sesuai agregasi journal lines.
- Account nonaktif tidak dapat dipilih untuk transaksi baru kecuali historical correction yang sah.

## 6.4 Transactions & Journal Engine

**FR-JRN-01:** Owner dapat membuat draft journal manual.  
**FR-JRN-02:** Sistem menyediakan preview debit/credit sebelum posting.  
**FR-JRN-03:** Posting hanya berhasil jika balanced, COA valid, period valid, dan idempotency check lolos.  
**FR-JRN-04:** Posted journal immutable.  
**FR-JRN-05:** Reversal membuat journal baru dan menghubungkan `reversal_of_journal_id`.  
**FR-JRN-06:** Journal lines mendukung memo, account, debit, credit, dan source linkage.  
**FR-JRN-07:** Nomor jurnal unik dan dihasilkan server-side.  
**FR-JRN-08:** Journal dapat memiliki attachment/source reference.

Acceptance:
- Journal tidak balance tidak dapat diposting.
- Double submit tidak menghasilkan dua journal.
- Reversal menjaga total ledger tetap seimbang.
- Error saat posting me-rollback seluruh perubahan.

## 6.5 Income & Expense

**FR-TXN-01:** Owner dapat memasukkan income, expense, transfer, refund, fee, asset purchase, debt repayment, dan receivable/payable settlement sesuai domain event.  
**FR-TXN-02:** Sistem menampilkan kategori dan COA mapping yang sesuai.  
**FR-TXN-03:** Transfer antar akun sendiri menghasilkan dua sisi asset/liability yang benar dan tidak masuk income/expense.  
**FR-TXN-04:** Transaction detail menampilkan source, status, journal impact, dan audit history.  
**FR-TXN-05:** Owner dapat menambahkan tag, notes, merchant/counterparty, dan attachment.

Acceptance:
- Transfer tidak menambah income/expense report.
- Pembayaran kartu kredit tidak menggandakan expense.
- Setiap transaksi posted memiliki journal reference.

## 6.6 Ingestion Inbox & Review Queue

**FR-ING-01:** Semua sumber eksternal masuk ke staging sebelum posting.  
**FR-ING-02:** Owner dapat melihat status received, parsed, needs_review, validated, posted, ignored, dan failed.  
**FR-ING-03:** Owner dapat melihat raw source metadata, extracted fields, parser/AI version, dan validation errors.  
**FR-ING-04:** Owner dapat memperbaiki field, confirm, reject, ignore, atau mark duplicate.  
**FR-ING-05:** Retry ingestion tidak boleh membuat source record atau journal ganda.  
**FR-ING-06:** Sistem menyimpan hubungan source document → ingestion record → normalized transaction → journal.

Acceptance:
- Source yang sama diproses ulang tidak menghasilkan duplicate posting.
- Record invalid masuk review/failure dengan alasan yang dapat ditindaklanjuti.
- Owner dapat menelusuri setiap journal ke source asal.

## 6.7 Email Integrations

**FR-EMAIL-01:** Sistem mendukung beberapa akun Gmail dan Outlook.  
**FR-EMAIL-02:** Koneksi menggunakan OAuth resmi dengan scope minimum yang tersedia.  
**FR-EMAIL-03:** User dapat memilih mailbox/folder/label yang dipantau bila provider mendukung.  
**FR-EMAIL-04:** Polling terjadwal digunakan pada localhost V1; webhook tidak wajib.  
**FR-EMAIL-05:** Sistem menyimpan provider message ID, thread ID, sender, subject, received time, attachment metadata, sync cursor/history.  
**FR-EMAIL-06:** Email tidak otomatis dianggap sebagai transaksi. Parser harus menemukan dokumen/indikasi finansial dan mengirimnya ke staging.  
**FR-EMAIL-07:** User dapat pause, disconnect, dan reconnect integration.  
**FR-EMAIL-08:** Token refresh, expired consent, rate limit, revoked access, dan provider outage ditangani tanpa kehilangan cursor/state.

Acceptance:
- Token tidak pernah dikirim ke browser.
- Disconnect menghentikan polling dan menghapus/menonaktifkan token sesuai kebijakan.
- Email yang sama tidak di-ingest dua kali.
- Kegagalan provider tercatat dan dapat di-retry.

Catatan: OAuth scopes, API quotas, provider limitations, dan consent screen harus diverifikasi saat implementasi. Jangan mengarang capability.

## 6.8 Document & Attachment Processing

**FR-DOC-01:** Sistem menerima PDF, PNG, JPG/JPEG, CSV, dan XLSX sesuai ukuran limit konfigurasi.  
**FR-DOC-02:** Validasi MIME berdasarkan isi file, ukuran, ekstensi, dan malware scanning adapter bila tersedia.  
**FR-DOC-03:** File disimpan pada storage non-public dengan random filename.  
**FR-DOC-04:** Sistem menyimpan checksum, MIME, size, source, uploader, and processing status.  
**FR-DOC-05:** PDF/image extraction dapat menggunakan parser/OCR adapter; hasil harus disimpan sebagai candidate extraction, bukan transaksi final.

Acceptance:
- File invalid/oversized ditolak.
- Path traversal dan executable upload tidak dapat dieksekusi.
- File dapat diakses hanya melalui authorized download route.

## 6.9 AI Extraction & Classification

**FR-AI-01:** Gemini diintegrasikan melalui interface provider-neutral.  
**FR-AI-02:** AI request hanya mengirim data minimum yang dibutuhkan.  
**FR-AI-03:** Response wajib mengikuti versioned JSON schema.  
**FR-AI-04:** Server memvalidasi amount, currency, date, merchant, reference, account hint, transaction type, category suggestion, and confidence.  
**FR-AI-05:** AI boleh menyarankan kategori/COA, tetapi final mapping ditentukan policy/rule engine atau owner.  
**FR-AI-06:** Timeout, rate limit, malformed output, model unavailable, dan quota exhaustion ditangani melalui retry/backoff dan review queue.  
**FR-AI-07:** Model ID, prompt version, schema version, execution time, and sanitized outcome dicatat.

Acceptance:
- Malformed response tidak pernah diposting.
- AI output tidak dapat memanggil database tools atau menjalankan financial action.
- Provider outage tidak menghilangkan source document.

## 6.10 Import & Historical Data

**FR-IMP-01:** CSV/XLSX import mendukung configurable column mapping.  
**FR-IMP-02:** Import berjalan melalui batch dengan preview sebelum commit.  
**FR-IMP-03:** Sistem menyediakan row-level validation errors.  
**FR-IMP-04:** Import batch memiliki checksum, file reference, mapping version, row count, success/failure count, dan status.  
**FR-IMP-05:** Import dapat diulang secara aman tanpa duplicate posting.  
**FR-IMP-06:** Opening balance dan historical transactions dipisahkan secara jelas.  
**FR-IMP-07:** PDF import dapat menggunakan extraction staging dan memerlukan review jika data tidak deterministik.

Acceptance:
- Satu row invalid tidak boleh menyebabkan silent partial posting.
- User dapat mengunduh error report.
- Batch dapat dibatalkan sebelum posting final.
- Duplicate detection menampilkan kandidat, bukan menghapus data secara otomatis.

## 6.11 Reconciliation

**FR-REC-01:** Owner dapat membuat reconciliation session per financial account dan statement period.  
**FR-REC-02:** Sistem mengimpor statement lines dan mencocokkan ke ledger transactions.  
**FR-REC-03:** Sistem menampilkan exact, suggested, unmatched, and duplicate candidates.  
**FR-REC-04:** Owner dapat confirm/unmatch pair.  
**FR-REC-05:** Sistem menghitung opening balance, closing balance, ledger balance, difference, dan unmatched count.  
**FR-REC-06:** Session tidak dapat ditutup jika difference non-zero kecuali owner memilih close-with-difference dengan alasan eksplisit dan audit trail.

Acceptance:
- Statement line tidak dapat dipasangkan ke dua transaksi sekaligus kecuali split/aggregate matching yang didukung.
- Closing balance dan difference dapat direproduksi dari data.
- Tidak ada adjustment otomatis untuk menyembunyikan selisih.

## 6.12 Accounts Payable & Receivable

**FR-AP-01:** Owner dapat mencatat bill/payable dengan counterparty, issue date, due date, line items, total, status, attachment, dan source.  
**FR-AP-02:** Owner dapat mencatat invoice/receivable dengan customer/counterparty, issue date, due date, line items, total, status, attachment, dan source.  
**FR-AP-03:** Payment mendukung partial payment dan multiple payment allocation.  
**FR-AP-04:** Accrual journal dibuat saat recognition event yang sesuai; payment settlement membuat jurnal pelunasan terpisah.  
**FR-AP-05:** Status outstanding, partially_paid, paid, overdue, void, dan disputed dihitung berdasarkan balance dan due date.  
**FR-AP-06:** Invoice/bill tidak dianggap lunas hanya karena email/dokumen diterima.

Acceptance:
- Partial payments menjumlah ke outstanding balance yang benar.
- Payment tidak membuat expense/income kedua jika sudah diakui pada accrual.
- Overpayment ditangani sebagai unapplied credit/refund, bukan saldo negatif tanpa penjelasan.

## 6.13 Budget

**FR-BUD-01:** Owner dapat membuat budget per periode dan kategori/COA.  
**FR-BUD-02:** Sistem menampilkan planned, actual, remaining, and utilization.  
**FR-BUD-03:** Actual dihitung dari posted journal sesuai kategori dan periode.  
**FR-BUD-04:** Transfer dan balance sheet movement tidak dihitung sebagai expense budget kecuali rule eksplisit.

## 6.14 Assets, Liabilities & Net Worth

**FR-WEALTH-01:** Sistem menampilkan asset dan liability berdasarkan saldo akun ledger.  
**FR-WEALTH-02:** Asset register dapat menyimpan item non-cash seperti kendaraan/perangkat/properti, acquisition date, cost, estimated current value, valuation date, notes, dan source.  
**FR-WEALTH-03:** Liability register dapat menyimpan pinjaman/kewajiban dengan principal, interest terms (opsional), outstanding amount, due schedule, and source.  
**FR-WEALTH-04:** Net worth = total assets - total liabilities pada tanggal snapshot.  
**FR-WEALTH-05:** Snapshot menyimpan valuation date dan provenance; estimated value harus dibedakan dari ledger book value.  
**FR-WEALTH-06:** Jangan menghitung saldo financial account dua kali melalui asset register dan ledger.

Acceptance:
- Setiap nilai memiliki sumber dan tanggal valuasi.
- Dashboard membedakan ledger value dan estimated market value.
- Transfer internal tidak mengubah net worth total.

## 6.15 Reports & Dashboard

**FR-RPT-01:** Dashboard menampilkan total asset, liability, net worth, income, expense, cashflow, account balances, upcoming due items, and review queue.  
**FR-RPT-02:** P&L disajikan per rentang tanggal berdasarkan posted accrual journals.  
**FR-RPT-03:** Balance Sheet disajikan as-of date dan harus balance.  
**FR-RPT-04:** Cashflow membedakan operating/investing/financing jika classification tersedia; minimal menampilkan cash in/out dan net movement.  
**FR-RPT-05:** Semua report mendukung date range dan drill-down ke journal/source.  
**FR-RPT-06:** Export CSV/XLSX/PDF dilakukan dengan audit event dan filter yang sama dengan tampilan.

Acceptance:
- P&L total dapat direkonsiliasi ke income/expense ledger.
- Balance Sheet memenuhi Assets = Liabilities + Equity.
- Report tidak memasukkan draft/reversed journal secara keliru.

## 6.16 Audit Trail & Backup

**FR-AUD-01:** Audit event dibuat untuk login, integration changes, imports, posting, reversal, reconciliation, exports, settings, and destructive actions.  
**FR-AUD-02:** Audit records tidak dapat diedit melalui UI.  
**FR-BKP-01:** Owner dapat membuat backup database dan file metadata/storage sesuai prosedur.  
**FR-BKP-02:** Backup diberi timestamp, checksum, dan status.  
**FR-BKP-03:** Restore procedure didokumentasikan dan diuji.  
**FR-BKP-04:** Backup lokal disimpan terpisah dari working database bila memungkinkan.

---

# 7. Non-Functional Requirements

## 7.1 Performance

- Pagination server-side untuk list.
- Hindari N+1 query pada dashboard dan transaksi.
- Query report menggunakan index yang relevan.
- Import dan AI processing dijalankan melalui queue/job, bukan request web panjang.
- Target awal p95 < 800 ms untuk halaman/list biasa pada dataset lokal yang realistis; report berat boleh asynchronous.
- Angka final divalidasi melalui benchmark dataset.

## 7.2 Reliability

- Gunakan DB transactions untuk posting, reversal, payment allocation, dan reconciliation confirmation.
- Queue jobs harus retry-safe dan idempotent.
- Failed jobs dapat dilihat dan di-retry oleh owner.
- Provider outage tidak boleh menghalangi input manual atau akses ledger.
- Scheduler tidak boleh menjalankan job yang sama secara bersamaan tanpa locking/idempotency.

## 7.3 Security & Privacy

- Laravel authentication/session security dan CSRF protection.
- Password disimpan menggunakan Laravel Hash (Argon2id/bcrypt sesuai konfigurasi), tidak pernah plaintext.
- Integration tokens dienkripsi at rest menggunakan Laravel encrypted casts/secure key management.
- Secrets hanya di `.env`/secret store dan tidak di-commit.
- Gunakan least privilege OAuth scopes.
- Jangan meminta/menyimpan bank password, PIN, OTP, CVV.
- Validate upload content, size, MIME, and storage path.
- File disimpan non-public.
- Rate limit auth, import, and provider-triggered operations.
- Escape output; cegah XSS, SQL injection, SSRF, path traversal, CSRF, and insecure direct object reference.
- Sanitize logs; mask account identifiers.
- Encrypt backup jika memungkinkan.
- Tidak mengirim seluruh mailbox atau seluruh dokumen ke AI; kirim data minimum dan relevan.
- Sediakan disconnect integration dan penghapusan token.
- Retention dan deletion policy untuk email/document data harus dapat dikonfigurasi.

## 7.4 Local Deployment

- Target V1 Windows localhost.
- Environment variables disediakan melalui `.env.example`.
- Scheduler/queue dijalankan dengan proses lokal yang terdokumentasi.
- Polling provider menggunakan Laravel Scheduler.
- Tidak wajib domain publik atau webhook.
- Storage lokal harus memiliki backup.
- README mencakup setup, migrate, seed, queue, scheduler, test, backup, restore.

## 7.5 UX & Accessibility

- Modern, premium, minimal fintech UI.
- Responsive desktop-first dengan dukungan tablet/mobile.
- Bahasa Indonesia konsisten.
- Light mode dan dark mode bila tidak menambah risiko scope besar.
- Empty/loading/error/success states pada semua halaman data.
- Tabel memiliki search, filter, sort, pagination, dan clear filters.
- Form menampilkan inline validation dan preview accounting impact.
- Aksi destructive memerlukan confirmation.
- Keyboard navigation dan semantic labels.
- Warna bukan satu-satunya indikator status.

---

# 8. Technical Architecture

## 8.1 Stack Wajib

| Layer | Teknologi |
|---|---|
| Backend | Laravel |
| Frontend | React |
| Bridge | Inertia.js |
| Language | TypeScript |
| Styling | Tailwind CSS |
| Database | MySQL 8.x (target) |
| Queue | Laravel Queue (database driver untuk local-first; Redis opsional di masa depan) |
| Scheduler | Laravel Scheduler |
| AI | Gemini API via provider interface |
| Email | Gmail API / Microsoft Graph via OAuth |
| File storage | Laravel filesystem, local private disk |
| Testing | Pest atau PHPUnit + frontend tests sesuai kebutuhan |

Jangan mengganti stack menjadi PHP native, PDO custom repository, Bootstrap, atau vanilla JavaScript.

## 8.2 Architecture Style

Gunakan modular monolith Laravel. Hindari microservices pada V1.

Layer:
- Presentation: React + Inertia pages/components.
- HTTP: Laravel routes/controllers/form requests/resources.
- Application: use-case/action services.
- Domain: accounting entities, value objects, policies, domain services.
- Infrastructure: Eloquent repositories bila diperlukan, MySQL, queue, filesystem, Gemini adapter, Gmail/Graph adapters.
- Cross-cutting: auth, audit, logging, idempotency, settings.

Financial posting logic wajib berada di service/domain layer, bukan controller atau frontend.

## 8.3 Suggested Laravel Structure

```text
app/
  Domain/
    Accounting/
      Actions/
      DTOs/
      Enums/
      Exceptions/
      Models/
      Services/
      ValueObjects/
    Transactions/
    Reconciliation/
    Ingestion/
    Wealth/
  Integrations/
    AI/
      Contracts/
      Gemini/
    Email/
      Gmail/
      MicrosoftGraph/
  Jobs/
  Http/
    Controllers/
    Requests/
    Middleware/
  Support/
    Audit/
    Idempotency/
    Money/
resources/
  js/
    components/
    layouts/
    pages/
    types/
database/
  migrations/
  seeders/
storage/
  app/private/
  logs/
tests/
  Feature/
  Unit/
```

Struktur boleh disesuaikan selama separation of concerns tetap dipertahankan.

## 8.4 Integration Contracts

Buat interface:
- `AIExtractionProvider`
- `EmailProvider`
- `StatementParser`
- `DocumentTextExtractor`
- `DuplicateDetectionService`

Setiap adapter memiliki timeout, retry/backoff, rate-limit handling, structured error, sanitized logging, dan contract tests. Jangan mengikat domain model ke response mentah vendor.

## 8.5 Background Jobs

Contoh jobs:
- `SyncEmailAccountJob`
- `ProcessEmailMessageJob`
- `ExtractDocumentTextJob`
- `ExtractFinancialDataJob`
- `ValidateIngestionRecordJob`
- `ImportStatementBatchJob`
- `RetryFailedIngestionJob`
- `GenerateReportExportJob`

Jobs harus memiliki unique/idempotency guard, retry policy, max attempts, failure status, dan observability.

---

# 9. Database Design

## 9.1 Database Conventions

- MySQL InnoDB, utf8mb4.
- Primary key BIGINT UNSIGNED atau ULID/UUID; pilih satu pola konsisten. Rekomendasi: BIGINT internal + ULID public identifier.
- Timestamps disimpan konsisten UTC; tampilkan dengan Asia/Jakarta.
- Nominal `DECIMAL(20,2)`.
- Foreign keys eksplisit.
- Index untuk FK, date filters, status, source identity, and lookup keys.
- Soft delete tidak digunakan untuk posted ledger records. Gunakan `archived_at` pada master data bila diperlukan.
- Hindari ENUM MySQL untuk status yang sering berkembang; gunakan string + PHP enum/domain validation atau lookup table.
- Posted ledger rows tidak dihapus.

## 9.2 Core Tables

### `users`
Single owner identity:
- `id`
- `public_id`
- `name`
- `email` unique
- `password`
- `email_verified_at` nullable
- `remember_token` nullable
- `created_at`, `updated_at`

### `user_settings`
- `id`
- `user_id` FK unique
- `base_currency` default `IDR`
- `timezone` default `Asia/Jakarta`
- `date_format`
- `locale`
- `preferences_json`
- timestamps

### `financial_accounts`
- `id`, `public_id`
- `name`
- `type`
- `provider_name` nullable
- `account_identifier_masked` nullable
- `currency`
- `coa_id` FK
- `opening_date`
- `is_active`
- `notes`
- timestamps

### `chart_of_accounts`
- `id`, `code` unique
- `name`
- `type`
- `normal_balance`
- `parent_id` nullable FK self
- `description` nullable
- `is_system`
- `is_active`
- timestamps

### `accounting_periods`
- `id`
- `name`
- `starts_on`
- `ends_on`
- `status` (`open`, `closed`)
- `closed_at` nullable
- timestamps

### `journals`
- `id`, `public_id`
- `journal_no` unique
- `journal_date`
- `description`
- `status`
- `currency`
- `source_type` nullable
- `source_id` nullable
- `reversal_of_journal_id` nullable FK self
- `idempotency_key` unique nullable
- `posted_at` nullable
- timestamps

### `journal_lines`
- `id`
- `journal_id` FK
- `line_no`
- `coa_id` FK
- `financial_account_id` nullable FK
- `description` nullable
- `debit` DECIMAL(20,2) default 0
- `credit` DECIMAL(20,2) default 0
- `counterparty` nullable
- timestamps
- unique (`journal_id`, `line_no`)

### `transactions`
Normalized business transaction:
- `id`, `public_id`
- `transaction_type`
- `transaction_date`
- `description`
- `merchant_or_counterparty` nullable
- `amount` DECIMAL(20,2)
- `currency`
- `status`
- `category_id` nullable FK
- `financial_account_id` nullable FK
- `journal_id` nullable FK unique
- `source_record_id` nullable FK
- `notes` nullable
- timestamps

### `transaction_categories`
- `id`, `name`, `type`
- `parent_id` nullable
- `default_coa_id` nullable FK
- `is_active`
- timestamps

### `counterparties`
- `id`, `name`, `type` (`person`, `merchant`, `organization`, `other`)
- `email` nullable
- `notes` nullable
- timestamps

## 9.3 Source & Ingestion Tables

### `email_integrations`
- `id`, `provider` (`gmail`, `outlook`)
- `email_address`
- `display_name` nullable
- `encrypted_access_token`
- `encrypted_refresh_token`
- `token_expires_at`
- `scopes_json`
- `sync_cursor` nullable
- `status`
- `last_synced_at`
- timestamps

### `integration_sync_runs`
- `id`, `integration_id` FK
- `started_at`, `finished_at`
- `status`
- `items_scanned`, `items_ingested`, `items_skipped`, `error_count`
- `error_summary` nullable
- timestamps

### `source_documents`
- `id`, `public_id`
- `source_type` (`email`, `upload`, `statement`, `marketplace`, `manual`)
- `source_account_id` nullable
- `external_id` nullable
- `thread_id` nullable
- `file_path` nullable
- `original_filename` nullable
- `mime_type` nullable
- `file_size` nullable
- `sha256`
- `received_at` nullable
- `metadata_json`
- timestamps
- unique source identity where provider supplies stable IDs

### `ingestion_records`
- `id`, `public_id`
- `source_document_id` FK
- `status`
- `parser_name` nullable
- `parser_version` nullable
- `ai_provider` nullable
- `ai_model` nullable
- `schema_version` nullable
- `extracted_payload_json` nullable
- `normalized_payload_json` nullable
- `confidence` nullable
- `validation_errors_json` nullable
- `duplicate_of_id` nullable FK self
- `processed_at` nullable
- timestamps

### `ingestion_events`
- `id`, `ingestion_record_id` FK
- `event_type`
- `actor_type`
- `payload_json` sanitized
- `created_at`

### `idempotency_keys`
- `id`
- `key` unique
- `operation`
- `request_hash`
- `result_reference` nullable
- `status`
- `expires_at` nullable
- timestamps

### `review_queue_items`
- `id`, `ingestion_record_id` FK unique
- `reason_code`
- `status` (`open`, `resolved`, `dismissed`)
- `resolution_type` nullable
- `resolved_at` nullable
- timestamps

## 9.4 Import & Reconciliation Tables

### `import_batches`
- `id`, `public_id`
- `source_document_id` FK
- `financial_account_id` FK
- `file_hash`
- `mapping_json`
- `status`
- `total_rows`, `valid_rows`, `invalid_rows`, `posted_rows`
- `started_at`, `completed_at`
- timestamps

### `import_rows`
- `id`, `import_batch_id` FK
- `row_number`
- `raw_data_json`
- `normalized_data_json`
- `validation_errors_json`
- `duplicate_candidate_id` nullable
- `status`
- `transaction_id` nullable FK
- timestamps
- unique (`import_batch_id`, `row_number`)

### `bank_statement_lines`
- `id`
- `import_batch_id` FK
- `financial_account_id` FK
- `external_reference` nullable
- `transaction_date`
- `description`
- `amount` DECIMAL(20,2)
- `direction`
- `running_balance` nullable
- `matched_status`
- timestamps

### `reconciliation_sessions`
- `id`, `public_id`
- `financial_account_id` FK
- `period_start`, `period_end`
- `opening_balance`
- `statement_closing_balance`
- `ledger_closing_balance`
- `difference`
- `status`
- `closed_at` nullable
- timestamps

### `reconciliation_matches`
- `id`
- `reconciliation_session_id` FK
- `bank_statement_line_id` FK
- `transaction_id` FK
- `match_type` (`exact`, `suggested`, `manual`, `split`, `aggregate`)
- `confirmed_at` nullable
- timestamps

## 9.5 AP/AR, Budget & Wealth Tables

### `bills`
- `id`, `public_id`
- `counterparty_id` FK
- `bill_number` nullable
- `issue_date`, `due_date`
- `currency`
- `subtotal`, `tax_amount`, `total_amount`, `paid_amount`, `outstanding_amount`
- `status`
- `source_document_id` nullable FK
- timestamps

### `bill_items`
- `id`, `bill_id` FK
- `description`
- `quantity` DECIMAL(12,3)
- `unit_price`, `amount` DECIMAL(20,2)
- `expense_coa_id` FK
- timestamps

### `invoices`
- Same lifecycle structure as bills, but represents receivable/customer invoice.
- Fields: counterparty, invoice number, issue/due date, subtotal, tax, total, paid, outstanding, status, source document.

### `invoice_items`
- `id`, `invoice_id` FK
- `description`, `quantity`, `unit_price`, `amount`
- `income_coa_id` FK
- timestamps

### `payments`
- `id`, `public_id`
- `payment_date`
- `amount`, `currency`
- `financial_account_id` FK
- `payment_type`
- `reference` nullable
- `journal_id` FK
- `source_document_id` nullable FK
- timestamps

### `payment_allocations`
- `id`, `payment_id` FK
- `bill_id` nullable FK
- `invoice_id` nullable FK
- `allocated_amount`
- timestamps
- Constraint: exactly one target (bill or invoice) per allocation row.

### `budgets`
- `id`
- `name`
- `period_type`
- `starts_on`, `ends_on`
- `status`
- timestamps

### `budget_lines`
- `id`, `budget_id` FK
- `coa_id` FK
- `planned_amount`
- timestamps

### `assets`
- `id`
- `name`, `asset_type`
- `acquisition_date`
- `acquisition_cost`
- `estimated_current_value` nullable
- `valuation_date` nullable
- `linked_coa_id` nullable FK
- `notes`
- timestamps

### `liabilities`
- `id`
- `name`, `liability_type`
- `initial_principal`
- `outstanding_amount`
- `interest_rate` nullable
- `start_date`, `due_date` nullable
- `linked_coa_id` nullable FK
- `notes`
- timestamps

### `net_worth_snapshots`
- `id`
- `snapshot_date`
- `total_assets`
- `total_liabilities`
- `net_worth`
- `valuation_method`
- `details_json`
- timestamps

## 9.6 Audit & Operations Tables

### `audit_logs`
- `id`
- `actor_type`, `actor_id` nullable
- `action`
- `entity_type`, `entity_id`
- `correlation_id` nullable
- `before_json` nullable
- `after_json` nullable
- `ip_address` nullable
- `user_agent` nullable
- `created_at`

### `failed_jobs`
Use Laravel standard failed jobs table.

### `job_batches`
Use Laravel standard job batches table when batching is enabled.

## 9.7 Database Constraints and Indexes

At minimum:
- Unique `chart_of_accounts.code`.
- Unique `journals.journal_no`.
- Unique `journals.idempotency_key` when non-null.
- Index `journals(journal_date, status)`.
- Index `journal_lines(coa_id, journal_id)`.
- Index `transactions(transaction_date, status, financial_account_id)`.
- Unique provider identity for email messages/documents where stable.
- Index `ingestion_records(status, created_at)`.
- Index `review_queue_items(status, created_at)`.
- Index statement lines by account/date/amount.
- Foreign keys with deliberate delete behavior; never cascade-delete posted financial history.
- Add DB constraints for nonnegative amounts where feasible; enforce debit/credit exclusivity in domain validation and tests.

## 9.8 ERD Overview

```mermaid
erDiagram
  USERS ||--|| USER_SETTINGS : has
  FINANCIAL_ACCOUNTS }o--|| CHART_OF_ACCOUNTS : maps_to
  JOURNALS ||--|{ JOURNAL_LINES : contains
  CHART_OF_ACCOUNTS ||--o{ JOURNAL_LINES : classifies
  FINANCIAL_ACCOUNTS ||--o{ JOURNAL_LINES : impacts
  TRANSACTIONS }o--o| JOURNALS : posts_as
  SOURCE_DOCUMENTS ||--o{ INGESTION_RECORDS : processed_into
  INGESTION_RECORDS ||--o| REVIEW_QUEUE_ITEMS : may_require
  IMPORT_BATCHES ||--|{ IMPORT_ROWS : contains
  IMPORT_BATCHES ||--o{ BANK_STATEMENT_LINES : creates
  RECONCILIATION_SESSIONS ||--o{ RECONCILIATION_MATCHES : contains
  BANK_STATEMENT_LINES ||--o{ RECONCILIATION_MATCHES : matched
  TRANSACTIONS ||--o{ RECONCILIATION_MATCHES : matched
  COUNTERPARTIES ||--o{ BILLS : receives
  COUNTERPARTIES ||--o{ INVOICES : issues
  BILLS ||--o{ PAYMENT_ALLOCATIONS : settled_by
  INVOICES ||--o{ PAYMENT_ALLOCATIONS : settled_by
  PAYMENTS ||--o{ PAYMENT_ALLOCATIONS : allocates
  BUDGETS ||--|{ BUDGET_LINES : contains
  CHART_OF_ACCOUNTS ||--o{ BUDGET_LINES : budgeted
```

This is a logical overview. Actual FK names and optionality must follow migrations and the detailed table definitions.

---

# 10. API & Application Actions

V1 uses Laravel web routes + Inertia for most UI operations. JSON endpoints are used for asynchronous integrations, imports, and machine-readable operations. Do not create a separate public API unless a real consumer requires it.

## 10.1 Route Groups

### Authentication
- `POST /login`
- `POST /logout`

### Dashboard
- `GET /dashboard`
- `GET /reports/overview-data`

### Chart of Accounts
- `GET /accounts`
- `POST /accounts`
- `PUT /accounts/{account}`
- `POST /accounts/{account}/archive`

### Financial Accounts
- `GET /financial-accounts`
- `POST /financial-accounts`
- `PUT /financial-accounts/{financialAccount}`
- `POST /financial-accounts/{financialAccount}/opening-balance`

### Journals & Transactions
- `GET /journals`
- `POST /journals`
- `GET /journals/{journal}`
- `POST /journals/{journal}/post`
- `POST /journals/{journal}/reverse`
- `GET /transactions`
- `POST /transactions`
- `GET /transactions/{transaction}`

### Ingestion & Review
- `GET /inbox`
- `GET /inbox/{ingestionRecord}`
- `POST /inbox/{ingestionRecord}/confirm`
- `POST /inbox/{ingestionRecord}/ignore`
- `POST /inbox/{ingestionRecord}/retry`
- `GET /review-queue`
- `POST /review-queue/{item}/resolve`

### Integrations
- `GET /settings/integrations`
- `GET /integrations/google/redirect`
- `GET /integrations/google/callback`
- `GET /integrations/microsoft/redirect`
- `GET /integrations/microsoft/callback`
- `POST /integrations/{integration}/disconnect`
- `POST /integrations/{integration}/sync`

OAuth callback paths and provider-specific parameters must follow verified provider documentation.

### Imports & Reconciliation
- `POST /imports/statement/preview`
- `POST /imports/statement/commit`
- `GET /imports/{batch}`
- `GET /reconciliations`
- `POST /reconciliations`
- `POST /reconciliations/{session}/match`
- `POST /reconciliations/{session}/unmatch`
- `POST /reconciliations/{session}/close`

### Reports & Wealth
- `GET /reports/profit-loss`
- `GET /reports/balance-sheet`
- `GET /reports/cashflow`
- `GET /wealth/net-worth`
- `POST /wealth/snapshots`
- `GET /budgets`
- `POST /budgets`

## 10.2 API Contract Rules

- Validate with Laravel Form Requests.
- Use policies for resource authorization.
- Use database transactions for financial writes.
- Use idempotency keys for retryable write operations.
- Return consistent validation and domain error structures.
- Never return access/refresh tokens.
- Do not expose internal exception traces to browser.
- Use pagination and bounded date ranges.
- Every financial mutation must return its resulting resource ID and status.
- Use Inertia redirect/flash patterns for normal UI actions; JSON response for async operations.

Example validation error:
```json
{
  "message": "Data transaksi tidak valid.",
  "errors": {
    "amount": ["Nominal harus lebih besar dari 0."],
    "journal_lines": ["Total debit dan kredit harus sama."]
  }
}
```

Example journal post result:
```json
{
  "data": {
    "journal_id": "01J...",
    "journal_no": "JRN-2026-000001",
    "status": "posted",
    "posted_at": "2026-12-15T15:00:00Z"
  }
}
```

---

# 11. UI / UX Specification

## 11.1 Design Direction

Modern personal-finance fintech product:
- Premium, minimal, calm, data-dense but readable.
- Neutral base palette with restrained accent color.
- Consistent spacing, typography, border, elevation, and chart semantics.
- Avoid corporate ERP look and role-specific dashboards.
- Avoid excessive gradients, glassmorphism, and decorative widgets that reduce clarity.

## 11.2 Primary Navigation

1. Dashboard
2. Transactions
3. Accounts
   - Financial Accounts
   - Chart of Accounts
4. Inbox & Review
5. Reconciliation
6. Bills & Invoices
7. Budget
8. Wealth
   - Assets
   - Liabilities
   - Net Worth
9. Reports
10. Settings
   - General
   - Integrations
   - Import Templates
   - Backup

Navigation may hide modules not yet implemented, but must not display dead links.

## 11.3 Dashboard Components

- Net worth summary with date comparison.
- Asset vs liability overview.
- Total balance by financial account.
- Income vs expense for selected period.
- Cashflow trend.
- Budget utilization.
- Upcoming bills/receivables.
- Unreviewed ingestion count.
- Recent transactions.
- Reconciliation status.

All metrics must drill down to underlying data. Do not use hardcoded chart values.

## 11.4 Transaction Table

Columns:
- Date
- Description / merchant
- Financial account
- Category
- Type
- Amount
- Source
- Status
- Actions

Filters:
- Date range
- Account
- Category
- Type
- Status
- Source
- Amount range

---

# 12. Testing Strategy & Acceptance Criteria

## 12.1 Unit Tests

Must cover:
- Money precision and rounding.
- Debit/credit balance.
- COA normal balance.
- Transfer classification.
- Card payment and debt repayment.
- Receivable/payable settlement.
- Partial payment allocation.
- Reversal journal.
- Period close rules.
- Duplicate detection.
- Idempotency behavior.
- Net worth calculations.
- AI schema validation and confidence policy.

## 12.2 Feature / Integration Tests

- Owner auth and session lifecycle.
- COA and financial account CRUD.
- Opening balance journal.
- Manual transaction posting.
- Journal posting rollback.
- Reversal flow.
- Import preview/commit.
- Re-import duplicate prevention.
- Email sync state and provider failure.
- Document upload security.
- Review queue resolution.
- Reconciliation matching and close.
- P&L and Balance Sheet.
- Backup and restore procedure.

## 12.3 Critical Acceptance Scenarios

### AC-LEDGER-01 — Balanced posting
Given a draft journal with debit equal to credit and valid accounts, when Owner posts it, then journal status becomes posted and all lines persist atomically.

### AC-LEDGER-02 — Reject unbalanced journal
Given a draft journal where debit differs from credit, when Owner posts it, then posting is rejected and no ledger mutation occurs.

### AC-LEDGER-03 — Immutable posted journal
Given a posted journal, when an update/delete request is attempted, then the system rejects it and requires reversal workflow.

### AC-LEDGER-04 — Idempotent posting
Given the same idempotency key and same request, when the request is retried, then the original result is returned and no second journal is created.

### AC-TXN-01 — Internal transfer
Given a transfer from the user's bank account to their e-wallet, when posted, then both account balances change correctly and income/expense reports remain unchanged.

### AC-TXN-02 — Credit card settlement
Given a credit card purchase already recorded as expense and liability, when the card bill is paid from bank, then liability and bank decrease without recording the purchase expense again.

### AC-ING-01 — Duplicate source
Given an email/document source already ingested, when the same source is synchronized again, then no duplicate source record or journal is created.

### AC-AI-01 — Invalid AI output
Given AI returns malformed JSON or invalid amount/date, when processing completes, then the record is marked failed/needs_review and never posted.

### AC-AI-02 — Ambiguous extraction
Given two possible financial accounts or uncertain transaction type, when extraction completes, then record enters review queue.

### AC-REC-01 — Reconciliation difference
Given statement closing balance differs from ledger closing balance, when Owner attempts to close session, then the difference is shown and cannot be silently adjusted.

### AC-RPT-01 — Balance Sheet
Given a set of posted journals, when Balance Sheet is generated as of a date, then Assets = Liabilities + Equity.

### AC-WEALTH-01 — No double counting
Given a bank account is already included in ledger assets, when net worth is calculated, then the same balance is not added again through asset register.

## 12.4 Quality Gates

- All critical accounting unit tests pass.
- All posted journal invariants pass against test fixtures.
- No duplicate posting in retry/replay tests.
- No critical/high security issue remains open.
- Import errors are visible and recoverable.
- Backup restore test succeeds.
- P&L and Balance Sheet reconcile to ledger.
- No dead buttons or placeholder routes in released scope.
- Manual UAT sign-off by owner.

---

# 13. Delivery Roadmap

Roadmap is capability-based, not an artificial fixed-duration promise.

## Phase 0 — Specification & Design
Deliverables:
- Approved PRD.
- Accounting event matrix.
- COA default template.
- ERD and migrations review.
- UI flow and design system.
- Provider feasibility notes for Gmail, Outlook, Gemini.

Exit gate:
- Critical open decisions closed.
- Financial examples reviewed and expected journal entries documented.

## Phase 1 — Foundation
Deliverables:
- Laravel + React/Inertia/TypeScript setup.
- MySQL configuration.
- Authentication single-owner.
- Settings and audit foundation.
- Private file storage.
- Queue and scheduler setup.
- CI and test baseline.

Exit gate:
- App boots locally, migrations pass, auth tests pass.

## Phase 2 — Accounting Core
Deliverables:
- COA.
- Financial accounts.
- Opening balances.
- Journal engine.
- Manual transaction entry.
- Posting, reversal, idempotency.
- Basic reports.

Exit gate:
- All ledger invariants and accounting scenarios pass.

## Phase 3 — Import & Reconciliation
Deliverables:
- CSV/XLSX import wizard.
- Mapping templates.
- Import batches and row errors.
- Duplicate detection.
- Statement lines.
- Reconciliation workflow.

Exit gate:
- Historical sample data imported and reconciled.

## Phase 4 — Email & AI Automation
Deliverables:
- Gmail OAuth connector.
- Outlook OAuth connector.
- Polling jobs.
- Attachment storage and parser.
- Gemini adapter.
- Structured extraction.
- Validation and review queue.
- Auto-post policy with conservative defaults.

Exit gate:
- Provider failures/retries tested.
- AI cannot bypass ledger validation.
- Ambiguous records reliably route to review.

## Phase 5 — Personal Wealth
Deliverables:
- Bills/invoices and payment allocations.
- Budgeting.
- Asset/liability registers.
- Net worth snapshots.
- Wealth dashboard.

Exit gate:
- No double-counting; reports reconcile.

## Phase 6 — Hardening & Internal Release
Deliverables:
- Security review.
- Performance review.
- Backup/restore runbook.
- UX polish.
- Documentation.
- Regression and UAT.

Exit gate:
- Critical acceptance tests pass and local deployment can be restored.

---

# 14. Risks & Mitigations

| Risk | Impact | Mitigation |
|---|---|---|
| AI extracts wrong amount/date | Incorrect ledger | Schema + business validation; review queue; source preview |
| Duplicate emails/imports | Double counting | Stable source IDs, hash, idempotency, unique constraints |
| Bank integration unavailable | Missing source data | CSV/XLSX import fallback; no assumed API access |
| Provider quota/rate limit | Sync delay | Queue, backoff, cursor persistence, retry |
| Incorrect transfer classification | Inflated income/expense | Explicit transaction types and accounting tests |
| Payment recorded as second expense | Financial misstatement | Separate accrual recognition and settlement journals |
| Token leakage | Account compromise | Encryption, least scope, masking, no frontend exposure |
| Local device failure | Data loss | Scheduled backup and restore drill |
| Scope expansion | Delayed release | Phase gates and backlog/change control |
| AI provider change | Integration breakage | Provider abstraction and contract tests |

---

# 15. Open Decisions

Items below are not assumed. Resolve them before the relevant feature enters implementation.

| ID | Question | Needed by |
|---|---|---|
| OQ-01 | Apakah seluruh akun Gmail/Outlook akan dipantau atau hanya label/folder tertentu? | Email integration |
| OQ-02 | Apakah auto-post diaktifkan sejak awal atau dimulai dengan review-first mode? | AI automation |
| OQ-03 | Berapa confidence threshold dan field wajib untuk auto-post? | AI automation |
| OQ-04 | Format bank/e-wallet/marketplace mana yang menjadi template import pertama? | Import |
| OQ-05 | Apakah foreign currency hanya disimpan sebagai source metadata atau perlu full accounting? | Currency |
| OQ-06 | Apakah asset valuation manual saja atau perlu sumber harga eksternal? | Wealth |
| OQ-07 | Berapa retensi email, attachment, dan source document? | Privacy |
| OQ-08 | Apakah backup harian cukup; berapa target RPO/RTO yang diinginkan? | Operations |
| OQ-09 | Apakah aplikasi tetap localhost-only atau kelak perlu remote access? | Deployment |
| OQ-10 | Apakah invoice/bill perlu OCR untuk dokumen berbahasa Indonesia dan format tidak standar? | Document processing |

## 15.1 Recommended Safe Defaults

Jika belum ada keputusan:
- Mulai dengan review-first mode; auto-post dimatikan sampai dataset uji cukup.
- Polling email dengan scope folder/label terbatas.
- CSV/XLSX import lebih dahulu daripada PDF statement parsing.
- IDR only untuk ledger V1.
- Asset valuation manual.
- Backup harian dengan backup sebelum perubahan besar.
- Localhost-only.

---

# 16. Definition of Ready & Definition of Done

## 16.1 Definition of Ready

Fitur boleh dikerjakan jika:
- Tujuan dan user outcome jelas.
- Actor dan permission jelas.
- Happy path dan failure path terdokumentasi.
- Data model dan state transition disepakati.
- Accounting impact dicontohkan untuk fitur finansial.
- Validation rules dan acceptance criteria dapat diuji.
- Dependency tersedia.
- Tidak ada open decision kritis yang mengubah arsitektur.

## 16.2 Definition of Done

- Requirement dan acceptance criteria terpenuhi.
- Migration dan rollback strategy tersedia.
- Unit, feature, dan integration tests lulus.
- Financial mutation atomic dan idempotent.
- Audit trail tersedia untuk aksi sensitif.
- UI memiliki loading/empty/error/success states.
- Tidak ada hardcoded financial data.
- Tidak ada dead button atau placeholder pada scope rilis.
- Dokumentasi setup dan operasional diperbarui.
- Backup/restore telah diuji untuk rilis yang menyimpan data nyata.

---

# 17. Implementation Handoff Prompt untuk Antigravity

Gunakan dokumen ini sebagai source of truth. Bangun AI Accountant secara bertahap, bukan sekaligus.

## Peran

Bertindak sebagai senior Laravel engineer, accounting-domain engineer, React/TypeScript engineer, database architect, QA, dan security reviewer.

## Konteks yang tidak boleh diubah

- Produk personal finance & wealth management.
- V1 single-owner, bukan finance perusahaan.
- Localhost Windows sebagai deployment awal.
- Laravel + React + Inertia.js + TypeScript + Tailwind CSS + MySQL.
- Accrual basis dan double-entry bookkeeping.
- IDR dan Asia/Jakarta.
- Gmail + Outlook multiple accounts melalui OAuth resmi dan polling lokal.
- Gemini melalui provider abstraction.
- AI hanya menghasilkan candidate extraction/classification; domain validation menentukan apakah dapat diposting.
- CSV/XLSX import adalah fallback penting untuk bank/e-wallet/marketplace.
- Jangan membangun SaaS, tenant, corporate roles, tax filing, atau payment execution pada V1.

## Aturan implementasi

1. Baca PRD secara keseluruhan sebelum mengubah kode.
2. Audit repository dan environment yang sudah ada sebelum membuat struktur baru.
3. Jangan menghapus atau menimpa data existing.
4. Buat implementation plan per phase dan laporkan dependency.
5. Implementasikan accounting domain service sebelum UI transaksi.
6. Gunakan decimal-safe arithmetic.
7. Posted journal immutable; koreksi melalui reversal.
8. Semua posting dan settlement harus transactional dan idempotent.
9. Transfer internal bukan income/expense.
10. Invoice bukan bukti pembayaran.
11. AI tidak boleh mengakses database secara langsung.
12. Jangan mengarang API capability atau OAuth scopes; verifikasi dokumentasi resmi sebelum integrasi.
13. Jika provider belum dapat diakses, implementasikan adapter contract dan mock/test adapter; jangan membuat koneksi palsu.
14. Jangan mengaktifkan auto-post sebelum validation policy dan test dataset disetujui.
15. Setiap phase harus memiliki migrations, tests, acceptance evidence, dan dokumentasi.
16. Jangan mengerjakan future scope sebelum core accounting invariant lulus.

## Urutan implementasi

- Phase 0: repository audit, architecture plan, accounting examples, ERD review.
- Phase 1: Laravel foundation, auth, settings, audit, queue, storage.
- Phase 2: COA, financial accounts, opening balances, journal engine, manual transactions.
- Phase 3: import batches, statement parsing, duplicate detection, reconciliation.
- Phase 4: Gmail/Outlook connectors, document processing, Gemini extraction, review queue.
- Phase 5: AP/AR, budgets, assets/liabilities, net worth.
- Phase 6: reports, security hardening, backup/restore, UAT.

## Reporting format after each phase

- What was implemented.
- Files/modules changed.
- Migrations and schema changes.
- Tests executed and results.
- Acceptance criteria passed/failed.
- Known limitations and open decisions.
- Risks and recommended next phase.

Do not claim a phase is complete unless tests and acceptance evidence support the claim.

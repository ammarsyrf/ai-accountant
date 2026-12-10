# Laporan Audit Fase 0 (Baseline vs PRD & PHASES)

> **Pembaruan 2026-12-11 — revisi alur inti sudah dikerjakan.** Tiga penyebab
> utama "email tidak pernah masuk ke keuangan" sudah diperbaiki:
>
> 1. **Pemicu otomatis ditambahkan.** `accountant:sync-emails` dijadwalkan tiap
>    10 menit (`routes/console.php`) dan sync awal di-queue saat login Google.
>    Sebelumnya tidak ada `Schedule::` sama sekali di repo.
> 2. **Fetch Gmail dibatasi pengirim & mengambil isi email.**
>    `GmailMessageFetcher` sekarang memakai `q: from:<domain> OR ... newer_than:30d`
>    dan `format=full`, lalu menyimpan body terenkripsi di
>    `source_messages.body_encrypted` (Outlook: `body.content`).
> 3. **Transaksi hasil email langsung dihitung.** `createCandidateTransaction`
>    kini membuat status `Confirmed`, dan laporan/dashboard memakai scope
>    `Transaction::counted()` (`confirmed` + `posted`). Sebelumnya semuanya
>    berstatus `candidate` sementara laporan hanya menjumlah `posted`, sehingga
>    total di Home selalu 0.
>
> Ditambahkan pula: `ParserPipeline` + `BankAlertParser` + `EwalletReceiptParser`
> (template parser dijalankan sebelum LLM), banner `needs_reauth` / belum
> terhubung di shell UI, dan tab Expenses sebagai tampilan default dashboard.
> Test suite: 78 passed (631 assertions).


Tanggal: 2026-12-08  
Acuan: `docs/PRD.md` (Bagian A, B, C) dan `docs/PHASES.md`

---

## 1. Ringkasan Eksekutif & Hasil Test Aktual

Audit ini menilai codebase M0-M14 eksisting (23 migration, arsitektur modular domain di `app/Domains/*`, UI React + Inertia + Tailwind) terhadap spesifikasi MVP di `docs/PRD.md`.

### Hasil `php artisan test` Aktual

```text
Command : php artisan test
Status  : Exit code 0
Tests   : 68 passed (577 assertions), 0 failed
Duration: 15.22s
```

Rincian suite yang lulus:
- `Tests\Unit\ExampleTest` (1)
- `Tests\Unit\Support\MoneyDecimalTest` (6)
- `Tests\Feature\AI\AiExtractionPipelineTest` (4)
- `Tests\Feature\Accounting\AccountingPeriodAndAuthTest` (2), `JournalReversalTest` (1), `LedgerPostingTest` (4)
- `Tests\Feature\Assistant\FinancialAssistantTest` (2)
- `Tests\Feature\Documents\DocumentAuthorizationTest` (1), `DocumentPipelineTest` (3)
- `Tests\Feature\ExampleTest` (1), `Tests\Feature\Foundation\FoundationHealthTest` (3)
- `Tests\Feature\Identity\AuthenticationTest` (3), `CrossOwnerAuthorizationTest` (2), `GoogleAuthTest` (2), `ProfileAndAuditTest` (2), `SecuritySupportTest` (2)
- `Tests\Feature\Imports\CsvImportAndOpeningBalanceTest` (2)
- `Tests\Feature\Ingestion\EmailSyncCursorAndIdempotencyTest` (2), `IngestionApiAndAuthorizationTest` (1)
- `Tests\Feature\Integrations\IntegrationCrossOwnerTest` (1), `OAuthIntegrationTest` (2), `TokenRefreshAndSyncIsolationTest` (2)
- `Tests\Feature\Planning\BudgetsAndGoalsTest` (1)
- `Tests\Feature\QA\ProductionReleaseCandidateTest` (2)
- `Tests\Feature\Reconciliation\DeduplicationAndReconciliationTest` (3)
- `Tests\Feature\Reports\FinancialReportsTest` (1)
- `Tests\Feature\Transactions\FinancialAccountTest` (1), `TransactionCrossOwnerTest` (1), `TransactionLifecycleAndPostingTest` (3)
- `Tests\Feature\Wealth\WealthAndNetWorthTest` (2), `WealthCrossOwnerTest` (1)
- `Tests\Arch\DomainBoundariesTest` (4)

---

## 2. Adaptasi PRD yang Sah (Disetujui, Bukan Penyimpangan)

Sesuai keputusan desain pada Fase 0, dua perbedaan teknis berikut dicatat sebagai **adaptasi PRD yang sah**:

1. **Database Engine MySQL 8 (Strict Mode + UTC Session) menggantikan PostgreSQL:**
   - Diverifikasi oleh `Tests\Feature\Foundation\FoundationHealthTest`. Kolom JSON didukung native di MySQL 8.
   - Queue lokal saat ini memakai driver `database` di `.env` dan dapat dialihkan ke `redis` + Horizon tanpa mengubah logika domain.
2. **Representasi Uang `DECIMAL(20,2)` + `App\Support\Money\MoneyDecimal` (`bcmath`, strict string, tanpa `float`) menggantikan `BIGINT` satuan terkecil:**
   - Diterapkan konsisten di seluruh tabel moneter (`journal_lines`, `financial_accounts`, `transactions`, `extraction_items`, `budgets`, `financial_goals`).
   - Dijaga oleh `Tests\Unit\Support\MoneyDecimalTest` dan `Tests\Arch\DomainBoundariesTest`.
   - Wajib dipertahankan secara konsisten untuk tabel baru yang akan ditambah nanti (`transaction_items`, `recurring_bills`, `weekly_recaps`).

---

## 3. Pemetaan 23 Migration Eksisting vs 15 Tabel PRD Bagian B

Total ada 23 file migration (`0001_01_01_000000` s.d. `000022`) yang membuat/mengubah **31 tabel**.

| Tabel PRD (Bagian B) | Status di Repo | Migration Terkait & Catatan |
| --- | --- | --- |
| `users` | Ada (perlu penyesuaian) | `000000`, `000003`, `000022`. Kurang `google_id`, `avatar_url`, `base_currency`, `weekly_recap_enabled`, `data_key_encrypted`, `deleted_at`. Ada kolom ekstra `role`. |
| `gmail_accounts` | Ada dengan nama lain | `000013` (`connected_accounts`) + `000014` (`sync_runs`, `sync_cursors`). Kurang `last_history_id`, `watch_expires_at`, `initial_sync_at`; enum `status` memakai `reauth_required`/`disconnected` (bukan `needs_reauth`/`revoked`). |
| `sender_registry` | Belum ada | Digantikan daftar statis di `config/ingestion.php`. Belum ada tabel global `sender_registry` dengan `from_patterns`, `subject_patterns`, `parser_class`, `parser_version`. |
| `source_emails` | Ada dengan nama lain (kurang enkripsi) | `000015` (`source_messages`, `ingestion_events`). Punya unique `(connected_account_id, external_message_id)`. Kurang `sender_id`, `parser_used`, `parser_version`, `confidence`, `error_message`; `subject` dan `snippet` masih plaintext. |
| `instruments` | Ada sebagai `financial_accounts` | `000009` (`financial_accounts`). Terikat wajib ke `chart_of_accounts`. Kurang kolom `last4` terindeks dan `sender_id`. |
| `categories` | Ada (khusus per user) | `000008` (`categories`). `user_id` tidak nullable (belum mendukung kategori bawaan global), kurang `icon` dan `color`. |
| `merchants` | Ada (khusus per user) | `000008` (`merchants`). `user_id` tidak nullable (belum mendukung kamus global), kurang kolom `aliases` (JSON). |
| `transactions` | Ada (adaptasi `DECIMAL(20,2)`) | `000010` (`transactions`). `user_id` memakai `restrictOnDelete`. Memakai `transaction_date` (`DATE`, bukan `occurred_at` `TIMESTAMP`). Kurang `merchant_raw`, `title`, `origin`, `needs_review`, `recurring_bill_id`, `deleted_at`. |
| `transaction_sources` | Ada | `000010` (`transaction_sources`). Punya `source_type`, `source_id`, `evidence_type`, tetapi belum ada `source_email_id` FK eksplisit, `role` (`primary_notification`/`merchant_receipt`/`statement`), `matched_by`, `match_score`. |
| `transaction_items` | Belum ada | Belum ada migration untuk rincian item struk (`qty`, `unit_amount`, `line_amount`, `kind`). |
| `recurring_bills` | Belum ada | Belum ada tabel `recurring_bills` (deteksi berulang di `FoundationStatusController` masih query ad-hoc tanpa tabel konfirmasi). |
| `weekly_recaps` | Belum ada | Belum ada tabel `weekly_recaps`. |
| `fx_rates` | Belum ada | Belum ada tabel `fx_rates` dan scheduler kurs harian. |
| `user_rules` | Belum ada | Belum ada tabel `user_rules` (`match_type`, `match_value`, `category_id`). |
| `audit_logs` | Ada | `000004` (`audit_logs`). Sudah menyimpan `user_id`, `action`, `old_values`, `new_values`, `ip_address`, `user_agent`, `correlation_id`. |

**Tabel ekstra di luar PRD yang ada di repo (18 tabel):**  
`password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `chart_of_accounts` (`000005`), `accounting_periods` (`000006`), `journal_entries`, `journal_lines` (`000007`), `assets`, `asset_valuations` (`000011`), `liabilities`, `liability_snapshots` (`000012`), `documents` (`000016`), `extraction_results`, `extraction_items`, `ai_usage_logs` (`000017`), `reconciliation_matches` (`000018`), `import_batches`, `import_rows` (`000019`), `budgets`, `financial_goals` (`000020`), `ai_conversations`, `ai_messages` (`000021`).

---

## 4. Temuan Audit: Sudah Sesuai, Menyimpang/Rusak, & Belum Ada

### 4.1 Daftar A: Sudah Sesuai dengan PRD

- **OAuth 2.0 Google Login & Koneksi Gmail dengan PKCE + State Validation:** `app/Http/Controllers/Web/Auth/GoogleAuthController.php` dan `app/Http/Controllers/Api/V1/Integrations/IntegrationController.php` memakai PKCE `S256` dan validasi `state` sesi (`OAuthIntegrationTest`, `GoogleAuthTest`).
- **Scope Gmail Ketat Read-Only:** `app/Domains/Integrations/Connectors/GmailOAuthConnector.php` (baris 20-28) hanya meminta `openid`, `email`, `profile`, `https://www.googleapis.com/auth/gmail.readonly`. Tidak ada scope tulis atau hapus email.
- **Enkripsi Token OAuth at-rest & Redaksi Serialisasi:** `App\Domains\Integrations\Services\IntegrationService.php` (baris 43-46) mengenkripsi token lewat `App\Support\Security\EncryptedCredential` (`Crypt::encryptString`). Model `ConnectedAccount.php` (baris 29) menyembunyikan `access_token_encrypted` & `refresh_token_encrypted` via `#[Hidden]`, dan `EncryptedCredential` meredaksi `[REDACTED]` pada `__toString()`, `jsonSerialize()`, dan `__debugInfo()`.
- **Auto-Refresh Token & Isolasi Kegagalan Sync per Akun:** Teruji pada `TokenRefreshAndSyncIsolationTest`.
- **Idempotensi Ingestion Email:** Terjamin oleh constraint `unique(['connected_account_id', 'external_message_id'])` di `source_messages` (`000015`) dan `idempotency_key` unik di `ingestion_events`.
- **Redaksi Secret, Budget Guard, & Validasi Skema AI:** `AiExtractionPipelineService.php` (baris 83-85, 245-254) meredaksi `Bearer`, `AIza...`, dan `password/pin/otp`, mencatat `ai_usage_logs`, dan menolak payload tidak valid (`AiExtractionPipelineTest`).
- **Isolasi Kepemilikan Multi-User & Audit Trail:** Trait `BelongsToOwner`, Policy per domain, dan `AuditLogger` teruji lewat seluruh tes `CrossOwnerAuthorizationTest` / `*CrossOwnerTest`.
- **UI Mobile-First + Transaksi Manual Drawer:** Sidebar collapse, drawer `+ Add` (`AppLayout.tsx`), ikon dinamis (`TransactionIcon.tsx`), filter transaksi (`Transactions/Index.tsx`), serta modal/drawer responsif sudah berjalan.

---

### 4.2 Daftar B: Menyimpang / Rusak (Dipisah per Tingkat Keparahan)

#### Tingkat KRITIS (Keamanan, Privasi Google OAuth / UU PDP, Integritas Data)

- **[K-01] Mengambil daftar & header semua email pribadi sebelum filter pengirim resmi (Melanggar FR-06, FR-08, & Google Limited Use):**
  - **File:** `app/Domains/Ingestion/Connectors/GmailMessageFetcher.php` (baris 30-62) dan `app/Domains/Ingestion/Services/EmailRelevanceFilter.php` (baris 28-48).
  - **Alasan:** `GmailMessageFetcher` memanggil `gmail/v1/users/me/messages` tanpa filter `q: (from:...)`, lalu mengambil metadata + `snippet` seluruh email masuk satu per satu sebelum difilter di PHP. Selain itu `EmailRelevanceFilter` meloloskan email berdasarkan kata umum (`order`, `credit`, `tax`) atau ekstensi lampiran `.pdf` apa pun meskipun pengirim tidak dikenal.
- **[K-02] Subjek email, cuplikan, dan hasil ekstraksi JSON tersimpan plaintext di database (Melanggar Aturan Tetap PHASES.md & PRD Bagian B §4):**
  - **File:** `database/migrations/0001_01_01_000015_create_source_messages_and_ingestion_events_tables.php` (baris 19-21), `000017_create_extraction_tables.php` (baris 22, 52), `000016_create_documents_table.php` (baris 25), `app/Domains/Ingestion/Models/SourceMessage.php`, `app/Domains/AI/Models/ExtractionResult.php`.
  - **Alasan:** `source_messages.subject`, `source_messages.snippet`, `extraction_results.extracted_json`, `extraction_items.raw_item_json`, dan `documents.extracted_text` belum memakai cast `encrypted` atau pembungkus `EncryptedCredential`.
- **[K-03] `GmailMessageFetcher` hanya meminta `format=metadata` tanpa mengambil body email:**
  - **File:** `app/Domains/Ingestion/Connectors/GmailMessageFetcher.php` (baris 59-62).
  - **Alasan:** Hanya header `From/Subject/Date` dan `snippet` singkat dari Gmail yang dibaca. Body `text/plain` dan `text/html` tidak pernah diunduh dan dinormalisasi, sehingga parser template (seperti struk item GoFood/OCBC) tidak dapat membaca detail transaksi yang tidak muncul di `snippet`.
- **[K-04] Hapus akun permanen (hard delete) terblokir FK `restrictOnDelete` & belum tersedia fitur hapus akun (Melanggar FR-34):**
  - **File:** `database/migrations/0001_01_01_000007_create_journal_entries_and_lines_tables.php` (baris 15), `000010_create_transactions_and_sources_tables.php` (baris 15, 56), `app/Http/Controllers/Web/Settings/ProfileController.php`.
  - **Alasan:** `journal_entries.user_id`, `transactions.user_id`, dan `journal_entries.transaction_id` memakai `restrictOnDelete()` sehingga penghapusan user di DB akan gagal dengan constraint error, dan belum ada endpoint/UI hapus akun permanen + revoke token.
- **[K-05] Penimpaan `refresh_token` saat OAuth ulang & revoke disconnect tidak menyentuh `refresh_token` (Melanggar FR-03, FR-04):**
  - **File:** `app/Domains/Integrations/Services/IntegrationService.php` (baris 44-46, 74-81).
  - **Alasan:** `connectFromOAuth()` mengisi `'refresh_token_encrypted' => $payload->refreshToken !== null ? ... : null`, sehingga jika Google tidak mengembalikan `refresh_token` baru saat re-auth, refresh token lama tertimpa `null`. Pada `disconnect()`, sistem hanya me-revoke `access_token_encrypted` (bukan `refresh_token_encrypted` bila access token sudah kedaluwarsa) dan memakai status `disconnected` alih-alih `revoked`.

#### Tingkat PENTING (Menyimpang dari Alur Fungsional PRD)

- **[P-01] Cursor sync memakai timestamp `after:`, bukan `last_history_id` & initial sync `newer_than:30d` (FR-06, FR-07):**
  - **File:** `app/Domains/Ingestion/Connectors/GmailMessageFetcher.php` (baris 33-35, 89-91).
  - **Alasan:** Cursor `after:<timestamp>` berisiko melewatkan email pada detik yang sama atau menarik seluruh riwayat inbox tanpa batas 30 hari pada initial sync, serta belum memakai Gmail `historyId` (`users.history.list`).
- **[P-02] Prioritas ekstraksi terbalik (LLM-first, bukan Template Parser-first) (FR-11, FR-12):**
  - **File:** `app/Domains/AI/Services/AiExtractionPipelineService.php` (baris 87-98) dan `app/Domains/AI/Providers/DeterministicExtractionFallback.php` (baris 34-45).
  - **Alasan:** Sistem memanggil Gemini lebih dulu untuk semua pesan saat `AI_ENABLED=true`, sedangkan jalur deterministik hanya berupa regex generik tanpa mengenal pengirim (`merchant => null`, tanpa `last4`, tanpa `items`).
- **[P-03] Rekonsiliasi multi-email belum menggabungkan bukti otomatis dengan jendela 48 jam + skor instrumen & merchant (FR-16..FR-18):**
  - **File:** `app/Domains/Reconciliation/Services/ReconciliationService.php` (baris 89-101) dan `000010_create_transactions_and_sources_tables.php` (baris 22).
  - **Alasan:** Fuzzy match ditahan ke `needs_review` tanpa skor gabungan jumlah + mata uang + jendela 48 jam + `last4` + kemiripan merchant (>= 0.6) dan belum ada alur `primary_notification` vs `merchant_receipt` untuk memperkaya `transaction_items`. Kolom `transaction_date` bertipe `DATE` (tanpa jam), kurang presisi untuk jendela 48 jam.
- **[P-04] Transaksi hasil email tertahan sebagai `candidate` & transaksi `posted` tidak bisa diedit langsung (FR-22, FR-24):**
  - **File:** `app/Domains/Reconciliation/Services/ReconciliationService.php` (baris 244-245), `app/Domains/Transactions/Services/TransactionService.php` (baris 119-121), `app/Http/Controllers/Web/FoundationStatusController.php` (baris 63).
  - **Alasan:** Transaksi email otomatis berstatus `candidate` (`auto_post => false`), sedangkan angka dashboard hanya menghitung `posted`. Sebaliknya transaksi `posted` dikunci oleh accounting immutability sehingga pengguna tidak bisa mengedit kategori/merchant/nominal atau menghapus transaksi manual secara langsung.
- **[P-05] `categories`, `merchants`, dan `financial_accounts` belum siap untuk kamus global & pencocokan `last4` (FR-13, FR-20, FR-21):**
  - **File:** `000008_create_categories_and_merchants_tables.php` dan `000009_create_financial_accounts_table.php`.
  - **Alasan:** `categories` dan `merchants` mewajibkan `user_id` NOT NULL dan `merchants` belum punya `aliases` (JSON); `financial_accounts` belum punya `last4` dan `sender_id`.
- **[P-06] Banner global `needs_reauth` & indikator progres initial sync belum ada di UI (FR-05, FR-06):**
  - **File:** `app/Domains/Integrations/Enums/ConnectionStatus.php` (baris 10), `resources/js/Layouts/AppLayout.tsx`, `resources/js/Pages/Integrations/Index.tsx`.
  - **Alasan:** Status `reauth_required` ada di backend, tetapi belum muncul sebagai banner peringatan persisten di shell UI dan halaman integrasi belum menampilkan progres real-time sinkronisasi 30 hari.

#### Tingkat KOSMETIK (Penamaan, Cakupan UI, & Konsistensi Bahasa)

- **[C-01] Penamaan tabel & status berbeda dari PRD Bagian B:** `connected_accounts` vs `gmail_accounts`, `source_messages` vs `source_emails`, `financial_accounts` vs `instruments`, `reauth_required`/`disconnected` vs `needs_reauth`/`revoked`.
- **[C-02] Menu navigasi memuat modul di luar MVP PRD:** `Tools` menampilkan Outlook, `Accounting` (CoA/Journals), `Wealth` (Assets/Liabilities), `Documents OCR`, `Budgets & Goals`.
- **[C-03] Bahasa antarmuka campuran Inggris dan Indonesia:** mayoritas label form/halaman memakai Bahasa Inggris sedangkan prompt AI Buddy & dokumen PRD memakai Bahasa Indonesia.

---

### 4.3 Daftar C: Belum Ada di Codebase (Cakupan Fase 1 s.d. Fase 7)

1. Tabel & seeder `sender_registry` (`slug`, `kind`, `from_patterns`, `subject_patterns`, `parser_class`, `parser_version`, `is_active`).
2. Kontrak parser PRD Bagian C: `EmailParser`, `NormalizedEmail`, `ParsedTransaction`, normalizer HTML ke plain text, `OcbcCardAlertParser`, `GojekReceiptParser`, `ParserPipeline`, interface `LlmExtractor`, serta folder `tests/Fixtures/emails/`.
3. Tabel `transaction_items` untuk rincian struk merchant (`item`, `delivery`, `fee`, `tax`, `discount`).
4. Fitur **merge manual** dan **unmerge** transaksi multi-sumber serta soft-delete (`deleted_at`) pada `transactions`.
5. Tabel `user_rules` dan alur *"terapkan kategori ke semua transaksi merchant ini"*.
6. Tabel `recurring_bills` + job deteksi harian (interval konsisten, nominal mirip, status `suggested`/`confirmed`/`dismissed`) + kalender dan estimasi sisa tagihan bulan ini.
7. Tabel `fx_rates` + scheduler kurs harian + konversi & simpan `fx_rate`/`amount_idr_estimate` transaksi valas.
8. Tabel `weekly_recaps` + job rekap mingguan hari Senin (`total_spent`, `vs_usual_delta`, merchant tersering, notifikasi in-app/email opsional).
9. Scheduler polling Gmail tiap 10 menit berbasis `last_history_id` dan endpoint webhook **Gmail Pub/Sub push watch**.
10. Fitur **Hapus Akun permanen** (hard delete semua tabel + revoke token) dan **Ekspor CSV** transaksi.
11. Halaman **Landing publik** (`"Mulai catat otomatis"`), layar **Persetujuan Privasi**, halaman **Kebijakan Privasi publik**, dan dokumen materi verifikasi Google OAuth / CASA.

---

## 5. Evaluasi Khusus #1: Domain `Accounting` (Double-Entry Ledger)

- **Apakah dibutuhkan untuk fitur di PRD?** **Tidak dibutuhkan untuk MVP PRD.** Seluruh fitur di PRD Bagian A (pengeluaran/pemasukan otomatis dari Gmail, filter, dedup, kategorisasi, tagihan rutin, kurs, rekap mingguan/bulanan) dapat dihitung langsung dari `transactions` + `financial_accounts` (`instruments`) tanpa `chart_of_accounts`, `accounting_periods`, `journal_entries`, dan `journal_lines`.
- **Apakah berlebihan untuk MVP?** **Ya, berlebihan jika menjadi gatekeeper alur utama.** Saat ini ketergantungan ke double-entry ledger justru menghambat PRD:
  1. Transaksi email berstatus `candidate` tidak otomatis masuk total pengeluaran dashboard sebelum user melakukan posting manual ke jurnal.
  2. Transaksi `posted` terkunci immutable sehingga melanggar kemudahan FR-22 (ubah kategori massal) dan FR-24 (edit/hapus transaksi manual langsung).
  3. Foreign key `restrictOnDelete` pada `journal_entries` dan `transactions` memblokir kebutuhan FR-34 (hard delete seluruh data akun pengguna).
- **Rekomendasi:** **Pertahankan domain `Accounting` di codebase (jangan dihapus karena 9 test ledger/periode/laporan sudah lulus stabil), tetapi LEPASKAN (decouple) alur MVP PRD dari keharusan posting jurnal.**  
  - Dashboard, filter, dan rekap MVP membaca langsung transaksi aktif dari `transactions`.  
  - Transaksi hasil parsing email dan input manual langsung aktif/terhitung tanpa perlu posting manual ke jurnal, serta dapat diedit/dihapus langsung.  
  - Modul `Accounting` dapat dijadikan fitur opsional/lanjutan di menu terpisah atau disinkronkan di belakang layar tanpa memblokir edit maupun hard-delete akun.
- **Estimasi usaha:** **Sedang**.

---

## 6. Evaluasi Khusus #2: Arsitektur Ekstraksi (`AiExtractionPipelineService` vs Template Parser + Fallback LLM)

- **Apakah AI pipeline sekarang bisa dipertahankan sebagai arsitektur utama?** **Tidak sebagai jalur utama, tetapi SANGAT LAYAK dipertahankan sebagai implementasi `LlmExtractor` fallback (Fase 7).**
- **Analisis teknis:**
  - **Mengapa tidak cocok sebagai jalur utama:** PRD menargetkan akurasi >98% untuk pengirim resmi, sync 500 email < 5 menit, dan efisiensi biaya LLM. Memanggil Gemini API untuk notifikasi bank/e-wallet yang formatnya terstruktur jauh lebih lambat, boros kuota token, dan berisiko inkonsistensi dibanding regex/DOM parser per pengirim. Di sisi lain, `DeterministicExtractionFallback` saat ini terlalu generik (`merchant => null`, tanpa `last4`, tanpa `items`).
  - **Mengapa tidak boleh dibuang:** `AiExtractionPipelineService` sudah memiliki fondasi keamanan & keandalan produksi yang lengkap: `redactSecrets()`, `ExtractionSchemaValidator`, `AiBudgetGuard`, pencatatan `ai_usage_logs`, dan error handling rate-limit.
- **Rekomendasi:** **Adopsi Arsitektur Hybrid sesuai PRD Bagian C:**
  1. **Jalur Utama (Fase 3):** `sender_registry` -> normalizer body email (`text` & `html`) -> `ParserPipeline` berisi parser template per pengirim (`OcbcCardAlertParser`, `GojekReceiptParser`, dst.).
  2. **Jalur Fallback (Stub di Fase 3, Aktif di Fase 7):** Buat interface `App\Parsers\Contracts\LlmExtractor`, lalu bungkus `AiExtractionPipelineService` sebagai implementasinya, khusus untuk email dari `sender_registry` yang gagal diparse oleh template (dengan aturan wajib `confidence < 0.7 -> needs_review = true`).
- **Estimasi usaha:** **Sedang**.

---

## 7. Rekomendasi Per Bagian & Estimasi Usaha

| Bagian / Modul | Keputusan | Estimasi Usaha | Rincian Tindakan (Fase 1 s.d. Fase 7) |
| --- | --- | --- | --- |
| 1. Fondasi Laravel, `MoneyDecimal`, & MySQL Schema Dasar | **Pertahankan (Adaptasi PRD)** | **Kecil** | Pertahankan `MoneyDecimal` dan MySQL strict mode; arahkan queue produksi ke Redis + Horizon saat deployment. |
| 2. Google OAuth & Manajemen Koneksi Gmail (`connected_accounts`) | **Perbaiki & Adaptasi** | **Kecil** | Tambah `google_id`/`avatar_url` di `users`; perbaiki agar `refresh_token` lama tidak tertimpa `null`; revoke `refresh_token` saat disconnect; tambah `last_history_id`, `watch_expires_at`, `initial_sync_at`, serta banner `needs_reauth`. |
| 3. Keamanan, Enkripsi Kolom Sensitif, Hapus Akun, & Ekspor CSV | **Perbaiki** | **Sedang** | Enkripsi `source_messages.subject`, `snippet`, dan hasil ekstraksi JSON; pastikan 0 isi email/token di log; ubah FK `restrictOnDelete` agar hard-delete akun (FR-34) bersih; tambah ekspor CSV (FR-35). |
| 4. Sinkronisasi Gmail & `sender_registry` | **Perbaiki & Bangun Baru Sebagian** | **Sedang** | Buat tabel + seeder `sender_registry` (OCBC, GoPay, Gojek, BCA, dll); batasi query Gmail ke `from_patterns` + `newer_than:30d`; ambil `format=full` khusus pengirim terdaftar; ganti cursor ke `last_history_id` + scheduler 10 menit (+ Pub/Sub di Fase 7). |
| 5. Pipeline Parser Email (`EmailParser` + Template + Adapter `LlmExtractor`) | **Bangun Baru + Adaptasi AI Lama** | **Sedang** | Bangun `EmailParser`, `NormalizedEmail`, `ParsedTransaction`, normalizer HTML, `OcbcCardAlertParser`, `GojekReceiptParser`, `ParserPipeline`, fixture `tests/Fixtures/emails/`, dan hubungkan `AiExtractionPipelineService` ke `LlmExtractor` di Fase 7. |
| 6. Transaksi, Instrumen (`last4`), Rekonsiliasi 48 Jam & Merge/Unmerge | **Perbaiki & Perluas** | **Sedang** | Tambah `occurred_at`, `merchant_raw`, `origin`, `needs_review`, `deleted_at`, `last4` instrumen, `transaction_items`; implementasikan `TransactionReconciler` 48 jam + skor gabungan; tambah UI merge/unmerge dan hapus/edit manual. |
| 7. Domain `Accounting` & Modul Non-MVP (`Wealth`, `Documents`, `Outlook`) | **Pertahankan tapi Decouple** | **Sedang** | Jangan hapus kode/test yang sudah lulus; lepaskan syarat `posted` dari dashboard/edit MVP dan pisahkan menu non-MVP agar alur pencatat otomatis tetap fokus. |
| 8. Kategorisasi Beraturan (`user_rules` + `merchants.aliases`) & Dashboard | **Perbaiki & Bangun Baru Sebagian** | **Sedang** | Buat tabel `user_rules`, dukungan kamus global + `aliases` di `merchants`, alur "terapkan ke semua transaksi merchant ini", dan perbandingan rata-rata periode di dashboard. |
| 9. Tagihan Rutin (`recurring_bills`), Kurs (`fx_rates`), & Rekap Mingguan (`weekly_recaps`) | **Bangun Baru** | **Sedang** | Bangun 3 tabel + scheduler deteksi berulang, fetch kurs harian + konversi valas, dan job rekap Senin pagi. |
| 10. Landing Page, Kebijakan Privasi, & Materi Verifikasi Google / CASA | **Bangun Baru** | **Kecil** | Buat landing publik, layar persetujuan privasi sebelum OAuth, halaman Kebijakan Privasi, dan dokumentasi kepatuhan scope `gmail.readonly`. |

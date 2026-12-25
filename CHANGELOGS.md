# CHANGELOGS — AI Accountant

Catatan perubahan dan status deploy proyek agar sesi baru tetap sinkron setelah limit/restart. Urutan terbaru di atas.

## Status Produksi Saat Ini
- **URL**: `https://ai-accountant.zenerie.my.id`
- **Folder Server**: `/home/zeneriem/ai-accountant` (bukan git repo; deploy via tarball SCP + `composer install --no-dev` + `php artisan optimize:clear`)
- **Database Produksi**: `zeneriem_accountant` (`localhost`, PHP `8.5.14`, 28 migrasi sukses, `SenderRegistrySeeder` ter-seed)
- **Google OAuth Client**: `AI-Accountant` (`ai-accountant-517317`) sudah terdaftar `https://ai-accountant.zenerie.my.id` (JS origin), `/auth/google/callback`, dan `/api/v1/integrations/oauth/gmail/callback`. Branding (`home`, `/privacy`, `/terms`) sudah tersimpan dan status Audience sudah **`In production`**.
- **Belum Selesai di Produksi**: Verifikasi branding & scope sensitif `gmail.readonly` (video demo + pengajuan di Data Access / Verification Center Google Cloud Console) agar peringatan *unverified app* dan batas `100 user cap` hilang.
- **Status Git**: Working tree bersih dan sinkron dengan `origin/main` (semua perubahan yang sudah di-deploy telah di-commit).

---

## 2026-12-25
- **Perbaiki navigasi & redesign `/privacy`, `/terms`, `AuthLayout`** — Buat `resources/js/Layouts/PublicLayout.tsx` (header sticky dengan logo Zenerie clickable ke `/`, nav aktif `Beranda` / `Cara kerja` / `Privasi` / `Ketentuan`, menu mobile responsive, toggle Terang/Gelap, tombol `Masuk`, footer konsisten). Pindahkan `Legal/Privacy.tsx` dan `Legal/Terms.tsx` ke `PublicLayout` dengan layout dokumen editorial lebar (`max-w-[720px]` + sidebar daftar isi) dan tombol `Kembali ke beranda` di bagian atas. `Landing.tsx` memakai `PublicLayout` yang sama. `AuthLayout.tsx` (`/login`, `/register`): logo header sekarang bisa diklik ke `/` dan ditambah tombol `Beranda` di header. Verifikasi: Vitest **14/14 (15/15)**, `npm run build` exit `0`.
- **Redesign `Landing.tsx` (skill `unslop`)** — Rombak `resources/js/Pages/Landing.tsx` menjadi asymmetric split hero dengan pratinjau aplikasi hidup (Pengeluaran Bulan Ini, grafik arus kas 6 bulan SVG, 4 transaksi contoh BCA/Bank Jago/OCBC dengan `tabular-nums`, status `gmail.readonly`), alur 3 langkah `#cara-kerja`, panel transparansi data Google dengan tautan jelas ke `https://ai-accountant.zenerie.my.id/privacy` dan `https://ai-accountant.zenerie.my.id/terms`, serta navigasi tenang memakai logo Zenerie. Skill `heydamir/unslop` disimpan di AI Brain (`skills/ui-ux/unslop`) dan dicatat di `SKILLS-INDEX.md` + `KATALOG-SKILL.md`. Verifikasi: Vitest **14/14 (15/15)**, `npm run build` exit `0`.
- **Logo Zenerie** — Pasang `public/images/zenerie-logo.jpg` di `BrandLogo.tsx` (dipakai di Landing, Login, Register, Privacy, Terms, dan Sidebar) serta favicon di `app.blade.php`. Symlink `images -> public/images` di server produksi. Verifikasi: Vitest **14/14 (15/15)**, `npm run build` exit `0`.
- **`dc68927`** — Tambah `resources/js/Pages/Landing.tsx` (tampil di `GET /` untuk guest, Dashboard tetap untuk user login via `app()->call([app(FoundationStatusController::class), '__invoke'])`) berisi deskripsi produk, akses `gmail.readonly`, transparansi data Google, serta tautan langsung ke `https://ai-accountant.zenerie.my.id/privacy` dan `https://ai-accountant.zenerie.my.id/terms`. Update `ExampleTest.php`. Verifikasi: Vitest **14/14 (15/15)**, `npm run build` exit `0`, `ExampleTest` + `FoundationHealthTest` **5 passed (29 assertions)**.
- **`699a3d5`** — Tambah halaman publik `/privacy` (`Legal/Privacy.tsx`) & `/terms` (`Legal/Terms.tsx`) + tautan footer di `AuthLayout.tsx` (kebutuhan verifikasi Google OAuth), perbaiki `IntegrationController::callback()` agar redirect ramah ke `/integrations` saat request browser (tidak dump JSON `Invalid OAuth state parameter.`), siapkan cron produksi `schedule:run` & `queue:work --stop-when-empty`. Verifikasi: Vitest **14/14 (15/15)**, `npm run build` exit `0`, `OAuthIntegrationTest` **2 passed (20 assertions)**.
- **`22f2ebd`** — `FinancialAssistantService.php`, `ExpenseCommand.php`, `AssistantWorkspaceController.php`, `FloatingAiBuddy.tsx`, `Assistant/Index.tsx`, `routes/web.php`, `AssistantExpenseChatTest.php` (catat pengeluaran via chat), `ReconciliationService.php` (auto-link `payment_method`), `format.ts` (label `email_message`), `routes/console.php` (`withoutOverlapping(2)`). Verifikasi: `AssistantExpenseChatTest` + `EmailToCountedTransactionTest` **5 passed (57 assertions)**.
- **`293094d`** — Tambah sapaan waktu sesuai `displayTimezone` (`Halo, selamat pagi/siang/sore/malam, <nama>`) di bagian atas Dashboard. Verifikasi: `Status.test.tsx` 1/1 passed, `npm run build` exit `0`.
- **`63eba6a`** — Ubah kartu utama (hero) Dashboard dari **Kekayaan Bersih** menjadi **Pengeluaran Bulan Ini** (`xl:col-span-5`, bawah: `Pemasukan` & `Arus Kas Bersih`), pindahkan **Kekayaan Bersih** ke kartu kedua (`xl:col-span-4`, bawah: `Aset Ledger`, `Total Liabilitas`, `Total Nilai Bersih`). Verifikasi: `Status.test.tsx` 1/1 passed, `npm run build` exit `0`.
- **`Status.tsx`** — Tambah sapaan waktu sesuai `displayTimezone` (`Halo, selamat pagi/siang/sore/malam, <nama>`) di bagian atas Dashboard. Verifikasi: `Status.test.tsx` 1/1 passed, `npm run build` exit `0`.
- **`63eba6a`** — Ubah kartu utama (hero) Dashboard dari **Kekayaan Bersih** menjadi **Pengeluaran Bulan Ini** (`xl:col-span-5`, bawah: `Pemasukan` & `Arus Kas Bersih`), pindahkan **Kekayaan Bersih** ke kartu kedua (`xl:col-span-4`, bawah: `Aset Ledger`, `Total Liabilitas`, `Total Nilai Bersih`). Verifikasi: `Status.test.tsx` 1/1 passed, `npm run build` exit `0`.
- **`c50c548`** — Redesign halaman `/login` & `/register` jadi **Google-only** (`AuthLayout.tsx`, `Login.tsx`, `Register.tsx`, `GoogleAuthButton.tsx`), hapus panel gelap & blok metadata `DECIMAL(20,2) Ledger` / `Pemilik Tunggal Localhost`, tambah toggle **Terang/Gelap**, hapus eyebrow uppercase, selaraskan test (`Login.test.tsx`, `Assistant/__tests__/Index.test.tsx`).
  - Verifikasi: Vitest **14/14 file (15/15 test)**, `npm run build` exit `0`, `GoogleAuthTest` **3 passed (41 assertions)**, kontras WCAG AA `>= 9.35:1`.
- Deploy awal ke DomaiNesia (`/home/zeneriem/ai-accountant`), pasang `.htaccess` (`DirectoryIndex public/index.php`, `Options -Indexes`, blokir dotfile/folder sensitif, rewrite ke `public/index.php`), symlink `build -> public/build` dan `favicon.svg -> public/favicon.svg`, `migrate --force` (28 migrasi), `SenderRegistrySeeder`, dan verifikasi `/login`, `/register`, `/build/manifest.json`, `/favicon.svg` HTTP `200`, `/.env` HTTP `403`.
- Tambah redirect URI produksi & JavaScript origin di Google Cloud Console untuk memperbaiki `Error 400: redirect_uri_mismatch`.
- Tambah rule wajib `.agents/rules/deploy-workflow.md` (`edit lokal → testing → git commit & push → deploy`).

## 2026-12-16
- **`c8fe456`** — Tambah `public/favicon.svg` & `BrandLogo.tsx`, tile icon sidebar rounded `h-8 w-8`, sidebar collapsible (`248px` ↔ `76px`) dengan burger icon, header mobile responsive, dan urutkan `/reconciliation` berdasarkan `COALESCE(extraction_items.transaction_date, transactions.transaction_date) DESC`.
- **`678fa64`** — Terapkan token desain Stitch (`Jost`, `Instrument Sans`, `Source Code Pro`, `Material Symbols Outlined`, `--text-*`), badge angka `pendingReviewCount` di sidebar, rombak `Status.tsx` (tabel Transaksi Terbaru), `Reconciliation/Index.tsx` (master-detail), `Planning/Index.tsx`, `Reports/Index.tsx`, perbaiki redraw Chart.js & ikon kotak `TransactionIcon.tsx`, perbaiki layout `items-start` di `Accounting` & `Transactions`, tambah pagination server-side **50 data/halaman** di `/transactions` & `/reconciliation`.
- **`ee368fa`** — Perbaiki parser Gmail (`BcaJournalParser`, `JagoPaymentParser`, `OcbcCardAlertParser`, dll.), aktifkan Gemini `gemini-3.5-flash-lite`, auto-sync 1 menit (`routes/console.php`), backfill 90 hari, dan UI/UX overhaul.

## 2026-12-15 s/d 2026-12-07
- **`6fbf29e`** — Enkripsi kolom sensitif, cascade FK hard delete, `sender_registry`, dan model domain MVP.
- **`3b8bed3`** — Reconnect alur Gmail → transaksi end-to-end.
- **`1e2b1e6`** — Role, dashboard Chart.js, modal catat transaksi cepat, ekstraksi email transaksi Gmail.
- **`d3c368b`** — M9–M14 (rekonsiliasi, impor CSV, laporan, anggaran, asisten AI, QA V1).
- **`0382a67`** — M1–M8 (identity, accounting double-entry, transaksi, wealth, integrasi, ingestion, dokumen, AI engine).
- **`ffd19a8`** — README awal AI Accountant.

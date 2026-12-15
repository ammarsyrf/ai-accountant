# PHASES.md: Rencana Pengerjaan

Sumber kebenaran requirement: `docs/PRD.md` (bagian A: PRD, B: Database, C: Parser).
Dokumen ini hanya mengatur **urutan dan batas** tiap fase.

## Aturan Kerja untuk Agent

1. Kerjakan **satu fase per tugas**. Jangan menyentuh fase berikutnya.
2. Sebelum koding: tulis rencana implementasi (daftar file yang dibuat/diubah), lalu tunggu persetujuan.
3. Jangan menambah fitur di luar PRD tanpa bertanya.
4. Setelah selesai: jalankan `php artisan test`, ringkas perubahan, tandai `[x]` pada fase di bawah, lalu **BERHENTI** dan tunggu perintah "lanjut".
5. Sebuah fase dianggap selesai hanya jika semua **Kriteria Selesai**-nya terpenuhi.

## Aturan Tetap (berlaku di semua fase)

- Stack: Laravel 13, MySQL 8, queue driver `database` (boleh pindah ke Redis + Horizon saat deploy), React + Inertia, Tailwind (mobile-first).
- Uang disimpan sebagai `DECIMAL(20,2)` lewat `App\Support\Money\MoneyDecimal`, jangan float. Tabel baru wajib mengikuti aturan uang yang sama.
- Scope Gmail hanya `gmail.readonly`. Jangan pernah meminta scope tulis.
- Token OAuth dan hasil ekstraksi email wajib dienkripsi. Jangan log isi email atau token.
- Semua job idempoten (aman dijalankan ulang).
- Setiap parser wajib punya unit test dengan fixture email.
- Kredensial hanya lewat `.env`, jangan di-hardcode atau di-commit.
- Commit kecil dan sering, satu commit per unit kerja yang logis.
- **Transaksi hasil email langsung dihitung tanpa posting jurnal.** Posting ke
  double-entry bersifat opsional, bukan syarat munculnya angka di dashboard
  (keputusan 2026-12-11, lihat `docs/AUDIT.md` §5).
- **Query Gmail wajib difilter pengirim** (`from:` dari `config/ingestion.provider_domains`).
  Jangan pernah menarik daftar seluruh mailbox.

- **Migration baru wajib additive.** Jangan mengubah atau menghapus file migration lama; tambahkan kolom/tabel/index lewat migration baru.
- **Regresi nol:** semua test yang sudah lulus harus tetap lulus di setiap akhir fase.
- **Menu non-MVP disembunyikan:** `Wealth`, `Documents`, `Outlook`, dan `Budgets` disembunyikan dari navigasi UI tanpa menghapus kode domain/halamannya.

## Status

- [x] Fase 0: Audit (selesai — `docs/AUDIT.md` disetujui, keputusan: perbaiki codebase)
- [x] Fase 1: Perbaikan Keamanan & Fondasi Data
- [x] Fase 2: Decouple MVP dari Ledger Akuntansi
- [ ] Fase 3: `sender_registry` & Sinkronisasi Gmail
- [ ] Fase 4: Parser Template & Adapter LLM
- [ ] Fase 5: Kategorisasi & Dashboard
- [ ] Fase 6: Tagihan Rutin, Kurs, Rekap Mingguan
- [ ] Fase 7: Fallback LLM, Kontrol Data, Hardening

---

## Fase 0: Audit (lewati jika repo masih kosong)

**Tujuan:** menilai kode yang ada terhadap PRD sebelum memutuskan perbaiki atau tulis ulang.

**Tugas**
- Bandingkan migration dengan skema PRD bagian B.
- Cek scope OAuth, enkripsi token, dan struktur parser.
- Jalankan `php artisan test` dan catat hasilnya.
- Tulis laporan tiga daftar: sudah sesuai, menyimpang/rusak (sebut file dan alasan), belum ada.
- Beri rekomendasi per bagian: perbaiki atau tulis ulang.

**Di luar cakupan:** mengubah file apa pun.

**Kriteria selesai**
- Laporan audit ada di `docs/AUDIT.md`.
- Saya sudah menyetujui rekomendasinya.

---

## Fase 1: Perbaikan Keamanan & Fondasi Data (Brownfield)

**Tujuan:** menutup temuan keamanan K-01 s/d K-05 dari `docs/AUDIT.md` dan memastikan data sensitif terenkripsi serta akun bisa di-hard-delete.

**Tugas**
1. **K-01:** Perbaiki query Gmail yang masih tanpa filter pengirim dan perketat `EmailRelevanceFilter` yang terlalu longgar.
2. **K-02:** Enkripsi kolom sensitif (`subject`, `snippet`, `extracted_json`, `raw_item_json`, `extracted_text`) yang masih plaintext di database lewat cast/mutator model dan migration additive bila perlu.
3. **K-03:** *(Catatan: tetap dikerjakan di Fase 3 — perubahan ke `format=full` saat sinkronisasi Gmail).*
4. **K-04:** Perbaiki foreign key `restrictOnDelete` lewat migration additive agar penghapusan akun dapat melakukan hard delete bersih tanpa terblokir constraint.
5. **K-05:** Perbaiki bug `refresh_token` tertimpa `null` saat re-auth, dan pastikan `refresh_token` di-revoke saat disconnect.

**Di luar cakupan:** mengubah alur ledger, sinkronisasi Gmail `format=full` (K-03 di Fase 3), atau parser baru.

**Kriteria selesai**
- Test pembuktian **K-01** lulus (query Gmail terfilter pengirim & `EmailRelevanceFilter` menolak email di luar kriteria).
- Test pembuktian **K-02** lulus (`subject`, `snippet`, `extracted_json`, `raw_item_json`, `extracted_text` tidak terbaca sebagai plaintext di DB).
- Test pembuktian **K-04** lulus (hard delete user menghapus seluruh data terkait tanpa error FK `restrictOnDelete`).
- Test pembuktian **K-05** lulus (`refresh_token` tidak tertimpa `null` saat re-auth, dan ter-revoke saat disconnect).
- Seluruh test yang sudah ada tetap lulus.

---

## Fase 2: Decouple MVP dari Ledger Akuntansi

**Tujuan:** transaksi dari email dan input manual langsung terhitung di dashboard serta bisa diedit/dihapus tanpa wajib posting jurnal double-entry.

**Tugas**
1. Lepaskan ketergantungan dashboard, daftar transaksi, dan ringkasan MVP dari tabel jurnal/ledger (`journal_entries`/`journal_lines`).
2. Pastikan transaksi hasil email dan transaksi manual (tunai) langsung masuk ke perhitungan dashboard.
3. Pastikan transaksi bisa dibuat, diedit, dan dihapus langsung di UI/API tanpa memblokir atau mewajibkan posting jurnal.
4. Pertahankan domain `Accounting` tetap ada sebagai fitur opsional (tidak dihapus, tidak wajib dipakai oleh alur MVP).
5. Sembunyikan menu non-MVP (`Wealth`, `Documents`, `Outlook`, `Budgets`) dari navigasi UI tanpa menghapus kodenya.

**Di luar cakupan:** menghapus domain Accounting, mengubah skema ledger lama, atau sinkronisasi Gmail baru.

**Kriteria selesai**
- Transaksi email dan manual langsung tampil dan terhitung akurat di dashboard tanpa posting jurnal.
- Edit dan hapus transaksi berjalan lancar tanpa error akuntansi.
- Menu `Wealth`, `Documents`, `Outlook`, `Budgets` tidak tampil di navigasi, namun route/kodenya tetap utuh.
- Seluruh test yang sudah ada tetap lulus + test alur transaksi non-ledger lulus.

---

## Fase 3: `sender_registry` & Sinkronisasi Gmail

**Tujuan:** sinkronisasi Gmail hanya menarik email dari pengirim terdaftar, menyimpan payload penuh secara idempoten, dan berjalan otomatis tiap 10 menit.

**Tugas**
1. Tambahkan tabel `sender_registry` (migration additive) dan seeder untuk pengirim awal (OCBC, GoPay, Gojek).
2. Perbarui `GmailMessageFetcher` / service sinkronisasi agar memakai query `from:(...) newer_than:30d` berdasarkan `sender_registry` aktif (bukan menarik seluruh mailbox).
3. Ambil pesan dengan `format=full` agar body HTML/teks tersedia untuk parser.
4. Simpan dan gunakan `last_history_id` untuk incremental sync.
5. Jadwalkan polling sinkronisasi tiap 10 menit di scheduler.
6. Pastikan idempotensi lewat unique `(gmail_account_id, gmail_message_id)` dan sediakan indikator progres serta aksi putuskan Gmail.

**Di luar cakupan:** parser template baru, dedup multi-email, Pub/Sub push (fase 7).

**Kriteria selesai**
- Initial sync hanya mengambil email dari `sender_registry` aktif dengan `newer_than:30d` dan `format=full`.
- Menjalankan sync dua kali tidak membuat duplikat.
- Incremental sync memakai `last_history_id` dan scheduler 10 menit terdaftar.
- Feature test dengan Gmail API yang di-mock lulus, dan seluruh test lama tetap lulus.

---

## Fase 4: Parser Template & Adapter LLM

**Tujuan:** email `pending` diparsing secara deterministik oleh template parser, dengan adapter `LlmExtractor` siap pakai sebagai fallback.

**Tugas**
1. Buat interface `EmailParser`, DTO `NormalizedEmail` dan `ParsedTransaction` (sesuai PRD bagian C).
2. Implementasikan `OcbcCardAlertParser`, `GojekReceiptParser`, dan `ParserPipeline` (termasuk normalizer HTML-ke-teks).
3. Buat adapter `LlmExtractor` yang membungkus `AiExtractionPipelineService` yang sudah ada.
4. Perbarui job pemrosesan email agar menyimpan hasil ke kolom terenkripsi, mengatur status (`parsed`/`skipped`/`failed`), dan membuat/memperbarui transaksi secara idempoten.
5. Tambahkan fixture email yang disamarkan di `tests/Fixtures/emails/` dan unit test per parser.

**Di luar cakupan:** dedup kompleks antar banyak email (atau gunakan `ReconciliationService` yang sudah ada jika belum disentuh), kategorisasi LLM penuh.

**Kriteria selesai**
- Setiap parser template lulus unit test dengan fixture email di `tests/Fixtures/emails/`.
- `LlmExtractor` membungkus `AiExtractionPipelineService` tanpa merusak test AI yang sudah ada.
- Email yang gagal parse berstatus `failed` dengan `error_message` dan job tidak crash.
- Seluruh test lama tetap lulus.

---

## Fase 5: Kategorisasi dan Dashboard

**Tujuan:** transaksi terkelompok dan bisa dianalisis (tabel yang sudah ada seperti `categories`, `merchants`, `transactions` cukup ditambah kolom lewat migration additive, jangan dibuat ulang).

**Tugas**
1. Kategorisasi berurutan: `user_rules` → kamus merchant global → "Lainnya".
2. Saat pengguna mengubah kategori, tawarkan "terapkan ke semua transaksi merchant ini".
3. Dashboard: total periode, per kategori, merchant teratas, perbandingan dengan rata-rata.
4. Filter: tanggal, kategori, sumber dana, pencarian merchant.
5. Tandai `needs_review` untuk transaksi dengan keyakinan rendah.

**Di luar cakupan:** kategorisasi LLM (fase 7).

**Kriteria selesai**
- Koreksi kategori tersimpan sebagai aturan dan berlaku untuk transaksi berikutnya.
- Dashboard menampilkan angka yang cocok dengan jumlah di daftar transaksi.
- Test kategorisasi dan agregasi lulus.

---

## Fase 6: Tagihan Rutin, Kurs, Rekap Mingguan

**Tujuan:** fitur turunan yang membuat produk terasa pintar (tabel yang sudah ada cukup ditambah kolom lewat migration additive jika kurang, jangan dibuat ulang).

**Tugas**
1. Deteksi tagihan berulang (merchant sama, nominal mirip, interval konsisten, minimal 2-3 kemunculan). Status `suggested`, pengguna konfirmasi atau tolak.
2. Kalender tagihan dan total perkiraan sisa tagihan bulan ini.
3. Kurs harian ke tabel `fx_rates` (scheduler). Transaksi mata uang asing menyimpan nominal asli, perkiraan rupiah, dan kurs yang dipakai.
4. Job rekap mingguan (Senin): total minggu lalu, selisih dari minggu biasa, merchant paling sering. Tampil in-app, email opsional.

**Kriteria selesai**
- Langganan bulanan terdeteksi dari data uji dan bisa dikonfirmasi.
- Transaksi USD tampil dengan nominal asli dan perkiraan rupiah.
- Rekap mingguan terbentuk dan idempoten (unique `user_id + week_start`).

---

## Fase 7: Fallback LLM, Kontrol Data, Hardening

**Tujuan:** siap dipakai pengguna sungguhan (tabel yang sudah ada seperti `audit_logs` cukup ditambah kolom lewat migration additive jika perlu, jangan dibuat ulang).

**Tugas**
1. Implementasi `LlmExtractor` (output JSON ketat, validasi sisi aplikasi, `confidence` < 0.7 → `needs_review`). Dipakai hanya untuk email dari pengirim di registry yang tidak cocok template.
2. Kategorisasi LLM sebagai langkah terakhir sebelum "Lainnya".
3. Hapus akun: hard delete semua data pengguna dan revoke token.
4. Ekspor data (CSV).
5. Audit log akses dan aksi sensitif.
6. Gmail push (Pub/Sub watch) menggantikan polling, polling tetap sebagai cadangan.
7. Review keamanan: enkripsi, rate limiting, header keamanan, pastikan tidak ada log berisi data email.
8. Draft materi verifikasi Google (kebijakan privasi, penjelasan penggunaan data, daftar scope).

**Kriteria selesai**
- Menghapus akun menghilangkan seluruh baris milik pengguna di semua tabel.
- Hasil LLM yang tidak valid ditolak dan tidak merusak data.
- Tidak ada token atau isi email di log aplikasi.
- Checklist verifikasi Google terisi.

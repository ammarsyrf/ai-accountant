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

- Stack: Laravel 11, PostgreSQL, Redis + Horizon, React + Inertia, Tailwind (mobile-first).
- Uang disimpan sebagai integer (satuan terkecil), jangan float.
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

## Status

- [x] Fase 0: Audit (hanya jika sudah ada kode dari percobaan sebelumnya)
- [ ] Fase 1: Fondasi
- [ ] Fase 2: Sinkronisasi Gmail
- [ ] Fase 3: Parser
- [ ] Fase 4: Dedup dan Transaksi Manual
- [ ] Fase 5: Kategorisasi dan Dashboard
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

## Fase 1: Fondasi

**Tujuan:** project berjalan, database lengkap, login Google berfungsi.

**Tugas**
1. Inisialisasi Laravel 11 + Inertia React + Tailwind. Konfigurasi PostgreSQL dan Redis.
2. Migration, model, dan factory untuk: `users`, `gmail_accounts`, `sender_registry`, `source_emails`, `instruments`, `categories`, `merchants`, `transactions`, `transaction_sources`, `transaction_items`, `recurring_bills`, `weekly_recaps`, `fx_rates`, `user_rules`, `audit_logs` (sesuai PRD bagian B).
3. Login Google lewat Socialite dengan scope `gmail.readonly`, `openid`, `email`, `profile`.
4. Simpan refresh token terenkripsi. Tangani status `needs_reauth` dan `revoked`.
5. Halaman: landing sederhana, halaman privasi (draft), daftar transaksi (kosong).
6. Seeder kategori bawaan.

**Di luar cakupan:** sinkronisasi email, parser, dedup, rekap.

**Kriteria selesai**
- `php artisan migrate:fresh --seed` berjalan tanpa error.
- Pengguna bisa login Google dan akun Gmail tersimpan dengan token terenkripsi.
- Token tidak terbaca sebagai plaintext di database.
- Test untuk alur login dan enkripsi token lulus.

---

## Fase 2: Sinkronisasi Gmail

**Tujuan:** email dari pengirim yang dikenal masuk ke `source_emails`.

**Tugas**
1. Service `GmailClient` (google/apiclient) dengan auto-refresh token dan backoff saat kena rate limit.
2. Job `FetchGmailMessages` untuk initial sync 30 hari, hanya dari pengirim aktif di `sender_registry`.
3. Idempotensi lewat unique `(gmail_account_id, gmail_message_id)`.
4. Seeder `sender_registry` untuk 3 pengirim contoh (OCBC, GoPay, Gojek).
5. Scheduler polling tiap 10 menit memakai `last_history_id`.
6. Indikator progres sync di UI.
7. Aksi "putuskan Gmail": revoke token Google dan hentikan sync.

**Di luar cakupan:** parsing isi email, Pub/Sub push (opsional di fase 7).

**Kriteria selesai**
- Initial sync memasukkan email ke `source_emails` berstatus `pending`.
- Menjalankan sync dua kali tidak membuat duplikat.
- Email dari pengirim di luar registry tidak pernah dibuka isinya.
- Feature test dengan Gmail API yang di-mock lulus.

---

## Fase 3: Parser

**Tujuan:** email `pending` berubah menjadi transaksi.

**Tugas**
1. Interface `EmailParser`, class `NormalizedEmail` dan `ParsedTransaction` (PRD bagian C).
2. `OcbcCardAlertParser` dan `GojekReceiptParser`, plus `ParserPipeline`.
3. Normalizer email: ambil body, bersihkan HTML menjadi teks.
4. Job `ParseSourceEmail`: simpan hasil ke `source_emails.extracted`, set status `parsed`, `skipped`, atau `failed`, lalu buat `transactions`.
5. Interface `LlmExtractor` dengan implementasi kosong (belum dipakai).
6. Fixture email di `tests/Fixtures/emails/` dan unit test per parser.

**Di luar cakupan:** dedup antar email, kategorisasi, fallback LLM sungguhan.

**Kriteria selesai**
- Setiap parser lulus test dengan fixture email asli (disamarkan).
- Email yang gagal parse berstatus `failed` dengan `error_message`, job tidak crash.
- Memproses `message_id` yang sama dua kali tidak membuat transaksi ganda.
- Daftar transaksi di UI menampilkan hasil parse.

**Prasyarat dari saya:** sampel email asli yang disamarkan ditaruh di `tests/Fixtures/emails/` sebelum fase ini dimulai.

---

## Fase 4: Dedup dan Transaksi Manual

**Tujuan:** satu transaksi dari banyak email tercatat sekali.

**Tugas**
1. `TransactionReconciler` (jumlah + mata uang + jendela 48 jam + instrumen + kemiripan merchant).
2. Gabungkan sumber ke `transaction_sources` dengan `role` yang benar. Struk merchant mengisi `transaction_items`.
3. UI detail transaksi: tampilkan semua email sumber dan field yang diekstrak.
4. Aksi merge manual dan unmerge.
5. Tambah, ubah, hapus transaksi manual (tunai).

**Di luar cakupan:** kategorisasi otomatis.

**Kriteria selesai**
- Tiga email untuk satu transaksi menghasilkan satu record dengan tiga sumber.
- Unmerge mengembalikan transaksi ke keadaan terpisah.
- Test dedup (cocok, tidak cocok, nyaris cocok) lulus.

---

## Fase 5: Kategorisasi dan Dashboard

**Tujuan:** transaksi terkelompok dan bisa dianalisis.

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

**Tujuan:** fitur turunan yang membuat produk terasa pintar.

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

**Tujuan:** siap dipakai pengguna sungguhan.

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

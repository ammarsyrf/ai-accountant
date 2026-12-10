# PRD & Desain Teknis: Pencatat Pengeluaran Otomatis dari Gmail

Versi 1.0 · Stack: Laravel + React + Inertia · Dokumen ini berisi tiga bagian: (A) PRD, (B) Desain database, (C) Contoh parser email.

## A. PRD

### 1. Ringkasan Produk

Aplikasi pencatat keuangan yang mencatat pengeluaran secara otomatis dengan membaca email notifikasi transaksi dari bank, e-wallet, dan toko online di Gmail pengguna. Pengguna tidak perlu mengetik apa pun. Pengguna cukup menghubungkan Gmail sekali, lalu sistem membaca, memparse, menggabungkan, dan mengelompokkan transaksi secara otomatis.

**Masalah yang diselesaikan:** orang malas atau lupa mencatat pengeluaran, padahal bank dan e-wallet sudah mengirim bukti transaksi lewat email setiap kali ada pembayaran.

**Nilai utama:** nol input manual, tanpa PIN/OTP/login m-banking, angka bisa ditelusuri ke email asalnya.

### 2. Tujuan dan Non-Tujuan

**Tujuan MVP**

- Pengguna dapat menghubungkan Gmail (read-only) dan melihat transaksi 30 hari terakhir.
- Transaksi baru masuk otomatis tanpa aksi pengguna.
- Satu transaksi yang muncul di beberapa email tercatat hanya sekali.
- Pengguna dapat menambah, mengubah, dan menghapus transaksi manual (untuk tunai).
- Rekap mingguan dan bulanan.

**Non-tujuan (di luar MVP)**

- Integrasi langsung ke API bank atau open banking.
- Mengirim, menghapus, atau mengubah email pengguna.
- Fitur investasi, budgeting lanjutan, dan multi-user keluarga.
- Aplikasi native iOS/Android (MVP berjalan sebagai web mobile-first).

### 3. Target Pengguna

| Persona | Kebutuhan |
| --- | --- |
| Karyawan/profesional muda | Tahu uang gaji habis ke mana tanpa repot mencatat |
| Freelancer | Memisahkan pengeluaran dan melihat tren bulanan |
| Pengguna banyak rekening/e-wallet | Satu tampilan untuk semua sumber dana |

### 4. Alur Pengguna Utama

1. Landing page lalu klik "Mulai catat otomatis".
2. Login Google (OAuth) dengan scope `gmail.readonly` dan `openid email profile`.
3. Layar penjelasan privasi, lalu pengguna menyetujui.
4. Sistem menjalankan *initial sync* 30 hari terakhir (job di antrian). UI menampilkan progres.
5. Transaksi pertama muncul. Pengguna bisa mengoreksi kategori atau merchant.
6. Setelah itu sync berjalan otomatis lewat Gmail push notification atau polling terjadwal.
7. Setiap Senin pengguna menerima rekap mingguan (in-app dan opsional email).
8. Pengguna bisa mencabut akses Gmail dan menghapus semua data dari pengaturan.

### 5. Kebutuhan Fungsional

#### 5.1 Autentikasi dan koneksi Gmail

- **FR-01** Login/registrasi lewat Google OAuth 2.0.
- **FR-02** Scope hanya `gmail.readonly`. Tidak boleh meminta scope tulis.
- **FR-03** Refresh token disimpan terenkripsi. Access token di-refresh otomatis.
- **FR-04** Pengguna dapat memutus koneksi. Sistem memanggil revoke token Google dan menghentikan sync.
- **FR-05** Jika token invalid (dicabut dari akun Google), sistem menandai akun *needs\_reauth* dan menampilkan banner.

#### 5.2 Sinkronisasi email

- **FR-06** Initial sync: ambil email 30 hari terakhir dari daftar pengirim yang dikenal (*sender registry*).
- **FR-07** Incremental sync: ambil email baru memakai `historyId` Gmail (Gmail push via Pub/Sub, dengan fallback polling tiap 5-15 menit).
- **FR-08** Hanya email dari domain/alamat di sender registry yang dibuka dan diproses. Email lain tidak dibaca isinya.
- **FR-09** Setiap email diproses idempoten (unique `gmail_message_id` per akun).
- **FR-10** Sync bersifat *queued* dan *rate-limit aware* (kuota Gmail API, backoff eksponensial).

#### 5.3 Parsing

- **FR-11** Parser berbasis template per pengirim (regex/DOM) sebagai jalur utama.
- **FR-12** Fallback ekstraksi LLM dengan output JSON terstruktur untuk format yang tidak dikenali. Hasil ditandai `confidence`.
- **FR-13** Field minimum: `amount`, `currency`, `merchant_raw`, `occurred_at`, `instrument` (4 digit kartu/rekening/e-wallet), `direction` (debit/kredit).
- **FR-14** Email non-transaksi (promo, OTP, newsletter) diabaikan dan dicatat sebagai `skipped`.
- **FR-15** Lampiran PDF e-statement bersifat opsional. Perlu password sehingga hanya diproses jika pengguna memasukkan password.

#### 5.4 Rekonsiliasi (dedup)

- **FR-16** Satu transaksi dapat memiliki banyak sumber (notifikasi bank, struk merchant, e-statement). Semuanya digabung ke satu record `transactions`.
- **FR-17** Aturan pencocokan: jumlah sama persis, instrumen sama (jika ada), selisih waktu dalam jendela tertentu (default 48 jam), dan kemiripan merchant (normalisasi dan fuzzy).
- **FR-18** Struk merchant memperkaya detail (rincian item). Notifikasi bank menjadi sumber kebenaran jumlah.
- **FR-19** Pengguna dapat memisah (*unmerge*) atau menggabung manual jika dedup salah.

#### 5.5 Kategorisasi

- **FR-20** Kategori default (Makanan, Transportasi, Belanja, Tagihan, Hiburan, Kesehatan, Lainnya).
- **FR-21** Urutan: aturan pengguna (merchant ke kategori) → kamus merchant global → LLM → "Lainnya".
- **FR-22** Saat pengguna mengubah kategori, tawarkan "terapkan ke semua transaksi merchant ini".

#### 5.6 Transaksi manual

- **FR-23** Tombol + untuk menambah transaksi (jumlah, merchant, kategori, tanggal, sumber dana).
- **FR-24** Transaksi manual dapat diedit dan dihapus.

#### 5.7 Mata uang asing

- **FR-25** Simpan nominal asli dan mata uangnya (misal USD 20,00).
- **FR-26** Tampilkan perkiraan rupiah memakai kurs harian. Simpan kurs yang dipakai saat konversi.

#### 5.8 Tagihan rutin dan langganan

- **FR-27** Deteksi pola berulang (merchant sama, nominal mirip, interval bulanan/mingguan/tahunan) minimal 2-3 kemunculan.
- **FR-28** Tampilkan kalender tagihan dan total perkiraan sisa tagihan bulan ini.
- **FR-29** Pengguna dapat mengonfirmasi atau menolak deteksi.

#### 5.9 Rekap dan dashboard

- **FR-30** Dashboard: total periode, perbandingan dengan rata-rata, per kategori, merchant teratas.
- **FR-31** Rekap Senin: total minggu lalu, selisih terhadap minggu biasa, merchant paling sering dikunjungi.
- **FR-32** Filter berdasarkan tanggal, kategori, sumber dana, pencarian merchant.

#### 5.10 Transparansi dan kontrol data

- **FR-33** Setiap transaksi menampilkan sumber email (pengirim, subjek, waktu) dan field yang diekstrak.
- **FR-34** Hapus akun: seluruh data pengguna dihapus permanen dan token dicabut.
- **FR-35** Ekspor data (CSV).

### 6. Kebutuhan Non-Fungsional

| Aspek | Target |
| --- | --- |
| Keamanan | Enkripsi at-rest (kolom sensitif dengan kunci per pengguna), TLS, token terenkripsi, audit log akses |
| Privasi | Patuh UU PDP. Minimalkan penyimpanan isi email: simpan hasil ekstraksi dan potongan seperlunya, bukan seluruh body |
| Performa | Transaksi pertama muncul < 60 detik setelah koneksi, sync 30 hari < 5 menit untuk 500 email |
| Keandalan | Job idempoten, retry dengan backoff, dead-letter queue untuk email gagal parse |
| Akurasi | Target parser template > 98% untuk pengirim yang didukung. Fallback LLM wajib ditinjau pengguna jika `confidence` rendah |
| Skalabilitas | Antrian terpisah per tahap (fetch, parse, reconcile) |

### 7. Kepatuhan Google OAuth

- `gmail.readonly` adalah *restricted scope*. Produksi publik memerlukan verifikasi aplikasi Google dan **security assessment CASA** oleh assessor terakreditasi.
- Siapkan: halaman privasi publik, penjelasan penggunaan data (Limited Use policy), domain terverifikasi, video demo alur OAuth.
- Selama pengembangan gunakan mode *Testing* (maksimal 100 test user).
- Data Gmail tidak boleh dipakai untuk iklan atau dijual, dan tidak boleh ditransfer ke pihak lain di luar tujuan fitur.

### 8. Arsitektur Sistem

```
Browser (React + Inertia)
   |
Laravel App (Auth, API, UI)
   |-- Queue (Redis + Horizon)
   |     |- FetchGmailMessages  (list + get)
   |     |- ParseMessage        (template, fallback LLM)
   |     |- ReconcileTransaction (dedup/merge)
   |     |- CategorizeTransaction
   |     |- DetectRecurring (terjadwal harian)
   |     |- SendWeeklyRecap (terjadwal Senin)
   |-- Scheduler (polling, kurs, rekap)
   |-- Google Pub/Sub webhook (Gmail push)
   |
MySQL/PostgreSQL     Redis      Object storage (opsional)
```

**Pilihan teknologi yang disarankan**

- Backend: Laravel 11+, Socialite (Google), Horizon untuk antrian.
- Gmail: `google/apiclient` (PHP).
- DB: PostgreSQL (JSONB untuk hasil ekstraksi) atau MySQL 8.
- LLM fallback: API Anthropic dengan output JSON ketat.
- Frontend: React + Inertia, Tailwind, mobile-first.

### 9. Metrik Keberhasilan

- Persentase pengguna yang mencapai "transaksi pertama muncul" setelah konek Gmail (aktivasi).
- Retensi minggu ke-4.
- Akurasi parsing (koreksi pengguna per 100 transaksi).
- Persentase duplikat yang berhasil digabung.
- Waktu rata-rata dari email diterima sampai transaksi tampil.

### 10. Risiko dan Mitigasi

| Risiko | Mitigasi |
| --- | --- |
| Format email bank berubah | Template berversi, monitoring tingkat gagal parse per pengirim, fallback LLM |
| Dedup salah gabung/pisah | Tampilkan sumber, sediakan merge/unmerge manual |
| Verifikasi/CASA Google lama dan mahal | Mulai lebih awal, batasi scope, kumpulkan beta user via mode Testing |
| Kebocoran data sensitif | Enkripsi, minimalkan data tersimpan, audit log, uji penetrasi |
| Bank tidak mengirim email | Input manual sebagai jalur cadangan |
| Biaya LLM | Template dulu, LLM hanya fallback, cache hasil per pola |

### 11. Roadmap

| Fase | Cakupan |
| --- | --- |
| 1 (MVP) | OAuth Gmail, sync 30 hari, parser 3 pengirim, daftar transaksi, input manual |
| 2 | Dedup multi-email, kategorisasi, dashboard, rekap mingguan |
| 3 | Tagihan rutin, kurs asing, fallback LLM, perluas pengirim |
| 4 | Verifikasi Google + CASA, peluncuran publik, aplikasi native |

---

## B. Desain Database

Skema logis (PostgreSQL). Terjemahkan ke migration Laravel. Semua tabel berkunci `user_id` agar mudah dihapus total.

### 1. users

```sql
users (
  id bigint pk,
  name varchar,
  email varchar unique,
  google_id varchar unique null,
  avatar_url varchar null,
  timezone varchar default 'Asia/Jakarta',
  base_currency char(3) default 'IDR',
  weekly_recap_enabled boolean default true,
  data_key_encrypted text,        -- kunci data per pengguna (dibungkus kunci aplikasi)
  created_at, updated_at, deleted_at null
)
```

### 2. gmail\_accounts

```sql
gmail_accounts (
  id bigint pk,
  user_id bigint fk -> users,
  google_email varchar,
  refresh_token_encrypted text,
  access_token_encrypted text null,
  token_expires_at timestamp null,
  scopes text,
  last_history_id varchar null,   -- untuk incremental sync
  watch_expires_at timestamp null, -- Gmail push watch
  status enum('active','needs_reauth','revoked') default 'active',
  initial_sync_at timestamp null,
  last_synced_at timestamp null,
  created_at, updated_at,
  unique (user_id, google_email)
)
```

### 3. sender\_registry (global, bukan per pengguna)

```sql
sender_registry (
  id bigint pk,
  slug varchar unique,            -- 'bca', 'ocbc', 'gopay', 'gojek'
  display_name varchar,
  kind enum('bank','ewallet','shop'),
  from_patterns jsonb,            -- ['*@bca.co.id', 'noreply@gojek.com']
  subject_patterns jsonb null,
  parser_class varchar,           -- App\\Parsers\\OcbcCardAlertParser
  parser_version int default 1,
  is_active boolean default true,
  created_at, updated_at
)
```

### 4. source\_emails

```sql
source_emails (
  id bigint pk,
  user_id bigint fk,
  gmail_account_id bigint fk,
  sender_id bigint fk -> sender_registry null,
  gmail_message_id varchar,
  gmail_thread_id varchar null,
  from_address varchar,
  subject_encrypted text,
  received_at timestamp,
  status enum('pending','parsed','skipped','failed') default 'pending',
  parser_used enum('template','llm') null,
  parser_version int null,
  confidence numeric(3,2) null,
  extracted jsonb null,           -- hasil ekstraksi (dienkripsi di level aplikasi)
  error_message text null,
  created_at, updated_at,
  unique (gmail_account_id, gmail_message_id)
)
```

Catatan: simpan hasil ekstraksi dan metadata, bukan body penuh. Jika perlu tautan "buka email asal", simpan `gmail_message_id` dan buat deep link ke Gmail.

### 5. instruments (sumber dana)

```sql
instruments (
  id bigint pk,
  user_id bigint fk,
  sender_id bigint fk null,
  type enum('bank_account','credit_card','debit_card','ewallet','cash'),
  label varchar,                  -- 'OCBC Voyage'
  last4 varchar(4) null,
  created_at, updated_at,
  unique (user_id, type, last4, sender_id)
)
```

### 6. categories

```sql
categories (
  id bigint pk,
  user_id bigint fk null,         -- null = kategori bawaan global
  name varchar,
  icon varchar null,
  color varchar null,
  parent_id bigint null,
  created_at, updated_at
)
```

### 7. merchants

```sql
merchants (
  id bigint pk,
  user_id bigint fk null,         -- null = kamus global
  canonical_name varchar,
  aliases jsonb,                  -- ['GOJEK JAKARTA ID', 'GoFood']
  default_category_id bigint fk null,
  created_at, updated_at
)
```

### 8. transactions

```sql
transactions (
  id bigint pk,
  user_id bigint fk,
  instrument_id bigint fk null,
  merchant_id bigint fk null,
  category_id bigint fk null,
  merchant_raw varchar,
  title varchar null,             -- nama ramah: 'Mie Gacoan'
  amount bigint,                  -- satuan terkecil (sen) agar tanpa float
  currency char(3) default 'IDR',
  amount_idr_estimate bigint null,
  fx_rate numeric(18,6) null,
  fx_rate_date date null,
  direction enum('debit','credit') default 'debit',
  occurred_at timestamp,
  origin enum('email','manual') default 'email',
  needs_review boolean default false,
  notes text null,
  recurring_bill_id bigint fk null,
  created_at, updated_at, deleted_at null,
  index (user_id, occurred_at),
  index (user_id, category_id, occurred_at)
)
```

### 9. transaction\_sources

Menghubungkan satu transaksi ke banyak email.

```sql
transaction_sources (
  id bigint pk,
  transaction_id bigint fk,
  source_email_id bigint fk,
  role enum('primary_notification','merchant_receipt','statement'),
  matched_by varchar null,        -- 'exact_amount+window+fuzzy_merchant'
  match_score numeric(3,2) null,
  created_at,
  unique (transaction_id, source_email_id)
)
```

### 10. transaction\_items (rincian dari struk)

```sql
transaction_items (
  id bigint pk,
  transaction_id bigint fk,
  name varchar,
  qty int default 1,
  unit_amount bigint null,
  line_amount bigint,
  kind enum('item','delivery','fee','tax','discount') default 'item'
)
```

### 11. recurring\_bills

```sql
recurring_bills (
  id bigint pk,
  user_id bigint fk,
  merchant_id bigint fk null,
  label varchar,
  expected_amount bigint,
  currency char(3) default 'IDR',
  interval enum('weekly','monthly','yearly'),
  day_of_period smallint null,    -- tanggal tagihan
  next_due_on date null,
  status enum('suggested','confirmed','dismissed') default 'suggested',
  created_at, updated_at
)
```

### 12. weekly\_recaps

```sql
weekly_recaps (
  id bigint pk,
  user_id bigint fk,
  week_start date,
  total_spent bigint,
  vs_usual_delta bigint null,
  top_merchant_id bigint null,
  top_merchant_count int null,
  transaction_count int,
  sent_at timestamp null,
  unique (user_id, week_start)
)
```

### 13. fx\_rates, user\_rules, audit\_logs

```sql
fx_rates (id, base char(3), quote char(3), rate numeric(18,6), rate_date date, unique(base,quote,rate_date))
user_rules (id, user_id, match_type enum('merchant','contains'), match_value varchar, category_id bigint, created_at)
audit_logs (id, user_id, action varchar, meta jsonb, ip varchar, created_at)
```

### Relasi ringkas

```
users 1-n gmail_accounts 1-n source_emails
users 1-n transactions n-n source_emails (via transaction_sources)
transactions n-1 instruments, merchants, categories, recurring_bills
transactions 1-n transaction_items
```

### Catatan desain

- **Uang disimpan sebagai integer** (satuan terkecil), jangan float.
- **Idempotensi** dijamin unique `(gmail_account_id, gmail_message_id)`.
- **Soft delete** pada transaksi agar unmerge/undo mudah, tetapi hapus akun harus *hard delete* semua tabel milik pengguna.
- Kolom sensitif (`subject_encrypted`, `extracted`, token) memakai enkripsi aplikasi (`Crypt` atau kunci per pengguna).

---

## C. Contoh Parser Email

### 1. Kontrak parser

Setiap parser menerima email ter-normalisasi dan mengembalikan `ParsedTransaction` atau `null`.

```php
<?php

namespace App\Parsers;

use Carbon\Carbon;

final class ParsedTransaction
{
    public function __construct(
        public int $amount,            // satuan terkecil (rupiah penuh untuk IDR)
        public string $currency,
        public string $merchantRaw,
        public Carbon $occurredAt,
        public ?string $last4,
        public string $direction = 'debit',
        public string $role = 'primary_notification',
        public array $items = [],
        public float $confidence = 1.0,
    ) {}
}

interface EmailParser
{
    public function supports(NormalizedEmail $email): bool;
    public function parse(NormalizedEmail $email): ?ParsedTransaction;
}

final class NormalizedEmail
{
    public function __construct(
        public string $from,
        public string $subject,
        public string $text,           // plain text hasil strip HTML
        public string $html,
        public Carbon $receivedAt,
    ) {}
}
```

### 2. Parser notifikasi kartu kredit (contoh format OCBC)

Berdasarkan format notifikasi seperti: kartu `-3079`, tanggal `16/09/26`, `GOJEK - IDR68,500.00`.

```php
<?php

namespace App\Parsers;

use Carbon\Carbon;

final class OcbcCardAlertParser implements EmailParser
{
    public function supports(NormalizedEmail $email): bool
    {
        return str_contains(strtolower($email->from), 'ocbc')
            && stripos($email->subject, 'Notifikasi Transaksi Kartu Kredit') !== false;
    }

    public function parse(NormalizedEmail $email): ?ParsedTransaction
    {
        $t = preg_replace('/\s+/', ' ', $email->text);

        // kartu: -3079
        preg_match('/-(\d{4})\b/', $t, $card);

        // tanggal: 16/09/26
        if (!preg_match('/(\d{2})\/(\d{2})\/(\d{2,4})/', $t, $d)) {
            return null;
        }

        // merchant - jumlah: GOJEK - IDR68,500.00
        if (!preg_match('/([A-Z0-9][A-Z0-9 \.\-&\/]+?)\s*-\s*(IDR|USD)\s*([\d,\.]+)/', $t, $m)) {
            return null;
        }

        $currency = $m[2];
        $amount = $this->toMinorUnits($m[3], $currency);
        $year = strlen($d[3]) === 2 ? 2000 + (int) $d[3] : (int) $d[3];

        $occurredAt = Carbon::create($year, (int) $d[2], (int) $d[1], 0, 0, 0, 'Asia/Jakarta');

        return new ParsedTransaction(
            amount: $amount,
            currency: $currency,
            merchantRaw: trim($m[1]),
            occurredAt: $occurredAt,
            last4: $card[1] ?? null,
        );
    }

    private function toMinorUnits(string $raw, string $currency): int
    {
        // Format email: 68,500.00 (koma ribuan, titik desimal)
        $clean = str_replace(',', '', $raw);
        $value = (float) $clean;

        // IDR: simpan rupiah penuh. USD: simpan sen.
        return $currency === 'IDR' ? (int) round($value) : (int) round($value * 100);
    }
}
```

Catatan: waktu pada notifikasi bank sering hanya tanggal. Untuk pencocokan, gunakan jendela tanggal (bukan jam) atau `received_at` email sebagai pembanding.

### 3. Parser struk merchant (contoh GoFood)

Struk memberi rincian item dan total, sehingga berperan sebagai `merchant_receipt`.

```php
<?php

namespace App\Parsers;

use Carbon\Carbon;

final class GojekReceiptParser implements EmailParser
{
    public function supports(NormalizedEmail $email): bool
    {
        return str_contains(strtolower($email->from), 'gojek')
            && stripos($email->subject, 'Struk pesanan') !== false;
    }

    public function parse(NormalizedEmail $email): ?ParsedTransaction
    {
        $t = $email->text;

        // Total pembayaran Rp68.500
        if (!preg_match('/Total pembayaran\s*Rp\s*([\d\.]+)/i', $t, $total)) {
            return null;
        }
        $amount = (int) str_replace('.', '', $total[1]);

        // Nama outlet: baris setelah "GoFood"
        $merchant = 'Gojek';
        if (preg_match('/GoFood\s+(.+?)\s*(?:\n|$)/u', $t, $mm)) {
            $merchant = trim($mm[1]);
        }

        // Item: "2 Mie Gacoan Lv. 3 26.000"
        $items = [];
        if (preg_match_all('/^(\d+)\s+(.+?)\s+([\d\.]+)$/mu', $t, $rows, PREG_SET_ORDER)) {
            foreach ($rows as $r) {
                $items[] = [
                    'qty' => (int) $r[1],
                    'name' => trim($r[2]),
                    'line_amount' => (int) str_replace('.', '', $r[3]),
                    'kind' => 'item',
                ];
            }
        }

        return new ParsedTransaction(
            amount: $amount,
            currency: 'IDR',
            merchantRaw: $merchant,
            occurredAt: $email->receivedAt,
            last4: null,
            role: 'merchant_receipt',
            items: $items,
            confidence: 0.9,
        );
    }
}
```

Penting: parser regex di atas adalah **contoh**. Format asli email tiap bank harus diuji dengan sampel email sungguhan (disamarkan) dan dibuat unit test per pengirim.

### 4. Pipeline: memilih parser dan fallback LLM

```php
<?php

namespace App\Services;

use App\Parsers\{EmailParser, NormalizedEmail, ParsedTransaction};

final class ParserPipeline
{
    /** @param EmailParser[] $parsers */
    public function __construct(
        private array $parsers,
        private LlmExtractor $llm,
    ) {}

    public function run(NormalizedEmail $email): array
    {
        foreach ($this->parsers as $parser) {
            if ($parser->supports($email)) {
                $result = $parser->parse($email);
                if ($result) {
                    return ['via' => 'template', 'data' => $result];
                }
            }
        }

        // Fallback: hanya untuk email dari pengirim yang ada di registry
        $result = $this->llm->extract($email);

        return $result
            ? ['via' => 'llm', 'data' => $result]
            : ['via' => null, 'data' => null];
    }
}
```

Prompt fallback LLM (ringkas):

```text
Sistem: Kamu mengekstrak data transaksi keuangan dari email. Balas HANYA JSON valid,
tanpa teks lain. Jika email bukan transaksi, balas {"is_transaction": false}.

Skema:
{
  "is_transaction": true,
  "amount": 68500,            // angka, tanpa pemisah
  "currency": "IDR",
  "merchant": "GOJEK",
  "occurred_at": "2026-09-16",
  "last4": "3079" | null,
  "direction": "debit" | "credit",
  "confidence": 0.0-1.0
}
```

Wajib memvalidasi hasil LLM di sisi aplikasi (tipe, rentang, mata uang valid). Jika `confidence` < 0.7, set `needs_review = true`.

### 5. Rekonsiliasi (dedup)

```php
<?php

namespace App\Services;

use App\Models\Transaction;
use App\Parsers\ParsedTransaction;
use Carbon\Carbon;

final class TransactionReconciler
{
    private const WINDOW_HOURS = 48;

    public function findMatch(int $userId, ParsedTransaction $p): ?Transaction
    {
        $from = $p->occurredAt->copy()->subHours(self::WINDOW_HOURS);
        $to   = $p->occurredAt->copy()->addHours(self::WINDOW_HOURS);

        $candidates = Transaction::query()
            ->where('user_id', $userId)
            ->where('amount', $p->amount)
            ->where('currency', $p->currency)
            ->whereBetween('occurred_at', [$from, $to])
            ->get();

        $best = null;
        $bestScore = 0.0;

        foreach ($candidates as $c) {
            $score = $this->score($c, $p);
            if ($score > $bestScore) {
                $best = $c;
                $bestScore = $score;
            }
        }

        return $bestScore >= 0.6 ? $best : null;
    }

    private function score(Transaction $c, ParsedTransaction $p): float
    {
        $score = 0.4; // jumlah + mata uang + jendela waktu sudah cocok

        if ($p->last4 && $c->instrument?->last4 === $p->last4) {
            $score += 0.3;
        }

        similar_text(
            $this->normalize($c->merchant_raw),
            $this->normalize($p->merchantRaw),
            $pct
        );
        $score += min(0.3, ($pct / 100) * 0.3);

        return $score;
    }

    private function normalize(string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($s));
    }
}
```

Catatan: merchant di notifikasi bank ("GOJEK JAKARTA ID") sering berbeda dengan struk ("Mie Gacoan, Kemang"). Karena itu skor tidak boleh bergantung pada nama saja. Jumlah, instrumen, dan waktu lebih berbobot. Tambahkan tabel alias merchant (`merchants.aliases`) agar "GOJEK" dikenali sebagai induk dari GoFood/GoRide.

### 6. Job Laravel (urutan eksekusi)

```php
// Alur per email
FetchGmailMessage::dispatch($account, $messageId)
    ->chain([
        new ParseSourceEmail($sourceEmailId),
        new ReconcileAndStoreTransaction($sourceEmailId),
        new CategorizeTransaction($transactionId),
    ]);
```

Konfigurasi pencarian Gmail untuk initial sync:

```php
$query = sprintf(
    '(%s) newer_than:30d',
    SenderRegistry::active()->get()
        ->flatMap(fn ($s) => $s->from_patterns)
        ->map(fn ($p) => 'from:' . ltrim($p, '*'))
        ->implode(' OR ')
);

$list = $gmail->users_messages->listUsersMessages('me', [
    'q' => $query,
    'maxResults' => 100,
]);
```

### 7. Pengujian

- Unit test per parser memakai fixture email nyata yang sudah disamarkan.
- Test dedup: tiga email untuk satu transaksi harus menghasilkan satu record dengan tiga sumber.
- Test idempotensi: memproses `message_id` yang sama dua kali tidak membuat duplikat.
- Dashboard internal: tingkat gagal parse per pengirim dan per versi parser.

---

## Langkah Berikutnya

1. Kumpulkan 5-10 sampel email asli (disamarkan) dari bank dan e-wallet yang kamu pakai untuk dijadikan fixture.
2. Buat project Laravel, set Google Cloud project dan OAuth consent screen (mode Testing).
3. Implementasikan alur: OAuth → fetch → parse satu pengirim → tampil di daftar transaksi.
4. Tambahkan dedup dan pengirim lain secara bertahap.
5. Mulai persiapan verifikasi Google/CASA sebelum rencana rilis publik.

<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Parsers;

/**
 * myBCA "Internet Transaction Journal" emails: a "Label : Value" table.
 * Reads fields by label instead of guessing from free text.
 */
final class BcaJournalParser extends AbstractTemplateParser
{
    private const LABELS = [
        'Status', 'Tanggal Transaksi', 'Jenis Transaksi', 'Jenis Transfer', 'Pembayaran Ke', 'Lokasi Merchant',
        'Pengakuisisi', 'Merchant PAN', 'Terminal ID', 'Sumber Dana', 'Customer PAN', 'Total Bayar', 'Total Tagihan',
        'Nominal Bayar', 'Nominal Tujuan', 'Nominal', 'Biaya Admin', 'Biaya', 'RRN', 'Nomor Referensi', 'No. Referensi',
        'Poket Tujuan', 'Poket Sumber', 'No. Rekening Poket Tujuan', 'No. Rekening Poket Sumber', 'Nama Penerima',
        'Rekening Tujuan', 'No. Rekening Tujuan', 'Bank Tujuan', 'Dari Rekening', 'No. BCA Virtual Account', 'Nama Perusahaan/Produk',
        'Nama', 'No. Handphone', 'Keterangan', 'Berita', 'Layanan Transfer', 'Tujuan Transaksi', 'Mata Uang Asal',
        'Mata Uang Tujuan', 'Simpan ke Daftar Transfer', 'Catatan', 'Mohon simpan', 'Alasan Gagal',
    ];

    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7,
        'agu' => 8, 'agt' => 8, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'des' => 12, 'dec' => 12];

    public function slug(): string
    {
        return 'bca-journal';
    }

    public function supports(NormalizedEmail $email): bool
    {
        return str_ends_with($email->senderDomain(), 'bca.co.id')
            && str_contains(strtolower($email->subject), 'internet transaction journal');
    }

    public function parse(NormalizedEmail $email): ?ParsedTransaction
    {
        $f = $this->fields($email->text);
        $status = strtolower($f['Status'] ?? '');
        if ($status === '' || str_contains($status, 'gagal')) {
            return null;
        }

        $jenis = $f['Jenis Transaksi'] ?? $f['Jenis Transfer'] ?? '';
        $money = $this->amount($f['Total Bayar'] ?? $f['Nominal Tujuan'] ?? $f['Nominal Bayar'] ?? $f['Nominal'] ?? $f['Total Tagihan'] ?? '');
        if ($money === null) {
            return null;
        }

        $type = 'expense';
        $direction = 'debit';
        $paymentStatus = str_contains($status, 'pending') || str_contains($status, 'proses') || str_contains($status, 'tertahan')
            ? 'pending'
            : 'paid';
        $category = null;
        $merchant = null;
        $lj = strtolower($jenis);
        $feeAmount = $this->amount($f['Biaya Admin'] ?? $f['Biaya'] ?? '');

        $rail = '';
        $railSource = strtoupper(($f['Layanan Transfer'] ?? '').' '.($f['Jenis Transfer'] ?? '').' '.$jenis);
        if (str_contains($railSource, 'BI-FAST') || str_contains($railSource, 'BIFAST')) {
            $rail = 'BI-FAST ';
        } elseif (str_contains($railSource, 'RTGS')) {
            $rail = 'RTGS ';
        } elseif (str_contains($railSource, 'SKN')) {
            $rail = 'SKN ';
        }

        if (str_contains($lj, 'reversal') || str_contains($lj, 'refund') || str_contains($lj, 'pengembalian') || str_contains($status, 'reversal')) {
            $type = 'refund';
            $direction = 'credit';
            $paymentStatus = 'refunded';
            $merchant = $this->title($f['Pembayaran Ke'] ?? $f['Nama Penerima'] ?? $f['Nama Perusahaan/Produk'] ?? '');
            $desc = 'Refund '.($merchant !== '' ? $merchant : 'BCA');
        } elseif ($lj === 'pembayaran qris') {
            $merchant = $this->title($f['Pembayaran Ke'] ?? '');
            $desc = 'QRIS '.$merchant;
        } elseif ($lj === 'transaksi poket') {
            // Own-pocket moves are internal transfers, never counted as income/expense.
            $type = 'transfer';
            $desc = str_contains($status, 'tambah')
                ? 'Pindah ke Poket '.($f['Poket Tujuan'] ?? '')
                : 'Tarik dari Poket '.($f['Poket Sumber'] ?? '');
        } elseif (str_starts_with($lj, 'e-wallet')) {
            $wallet = $this->title(trim(str_ireplace(['e-Wallet -', 'TOPUP'], '', $jenis)));
            $merchant = $wallet;
            $desc = 'Top Up '.$wallet;
            $category = 'Transfer & Top Up';
        } elseif (str_contains($lj, 'virtual account')) {
            $company = $f['Nama Perusahaan/Produk'] ?? '';
            $product = trim(str_contains($company, '/') ? substr($company, strrpos($company, '/') + 1) : $company);
            $product = trim((string) preg_replace('/\s+(?:Tagihan|No\.?|Nominal|Total).*$/i', '', $product));
            $merchant = $this->title($product !== '' ? $product : 'Virtual Account');
            $note = $f['Keterangan'] ?? '';
            $desc = 'Bayar '.$merchant.(str_starts_with(strtolower($note), 'kirim ke') ? ' ('.$note.')' : '');
        } elseif (str_contains($lj, 'transfer masuk') || str_contains($lj, 'dana masuk') || str_contains($lj, 'uang masuk')) {
            $type = 'income';
            $direction = 'credit';
            $merchant = $this->title($f['Nama'] ?? $f['Nama Penerima'] ?? '');
            $desc = 'Transfer '.$rail.'masuk'.($merchant !== '' ? ' dari '.$merchant : '');
        } elseif (str_starts_with($lj, 'transfer ke')) {
            $merchant = $this->title($f['Nama Penerima'] ?? '');
            $desc = 'Transfer '.$rail.'ke '.$merchant;
            $category = 'Transfer & Top Up';
        } else {
            $desc = $jenis !== '' ? $jenis : 'Transaksi BCA';
        }

        $refRaw = $f['Nomor Referensi'] ?? $f['No. Referensi'] ?? null;
        $reference = $refRaw !== null && preg_match('/^([A-Za-z0-9\-\/]+)/', trim($refRaw), $rm) === 1
            ? $rm[1]
            : null;

        return new ParsedTransaction(
            amount: $money,
            currency: 'IDR',
            merchant: $merchant !== '' ? $merchant : null,
            occurredAt: $this->date($f['Tanggal Transaksi'] ?? '') ?? $email->receivedAt->setTimezone('Asia/Jakarta')->toDateString(),
            direction: $direction,
            reference: $reference,
            description: mb_substr(trim($desc), 0, 200),
            paymentMethod: 'BCA',
            confidence: 0.97,
            transactionType: $type,
            suggestedCategory: $category,
            feeAmount: $feeAmount,
            paymentStatus: $paymentStatus,
        );
    }

    /** @return array<string, string> */
    private function fields(string $text): array
    {
        $flat = (string) preg_replace('/\s+/u', ' ', $text);
        $labels = array_map(static fn (string $l): string => preg_quote($l, '/'), self::LABELS);
        usort($labels, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $alt = implode('|', $labels);
        preg_match_all('/(?<![A-Za-z.])('.$alt.')\s*:\s*(.*?)(?=\s+(?:'.$alt.')\s*:|\s+Mohon simpan|$)/u', $flat, $m, PREG_SET_ORDER);

        $out = [];
        foreach ($m as $row) {
            $out[$row[1]] ??= trim($row[2]);
        }

        return $out;
    }

    private function amount(string $raw): ?string
    {
        if (preg_match('/IDR\s*([0-9][0-9.,]*)/i', $raw, $m) !== 1) {
            return null;
        }
        $n = $this->normalizeAmount($m[1], 'IDR');

        return $n === null ? null : $this->toMinorUnits($n, 'IDR');
    }

    private function date(string $raw): ?string
    {
        if (preg_match('/(\d{1,2})\s+([A-Za-z]{3})\w*\s+(\d{4})/', $raw, $m) !== 1) {
            return null;
        }
        $month = self::MONTHS[strtolower($m[2])] ?? null;

        return $month !== null && checkdate($month, (int) $m[1], (int) $m[3])
            ? sprintf('%04d-%02d-%02d', (int) $m[3], $month, (int) $m[1]) : null;
    }

    private function title(string $s): string
    {
        $s = trim((string) preg_replace('/\s+/', ' ', $s));

        return $s === strtoupper($s) ? ucwords(strtolower($s)) : $s;
    }
}

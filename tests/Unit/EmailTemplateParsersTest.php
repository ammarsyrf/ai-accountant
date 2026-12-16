<?php

declare(strict_types=1);

use App\Domains\Ingestion\Parsers\BcaJournalParser;
use App\Domains\Ingestion\Parsers\JagoPaymentParser;
use App\Domains\Ingestion\Parsers\NormalizedEmail;
use Carbon\CarbonImmutable;

function bcaMail(string $body): NormalizedEmail
{
    return NormalizedEmail::fromMessage('BCA <bca@bca.co.id>', 'Internet Transaction Journal', $body, CarbonImmutable::parse('2026-12-10 16:00', 'UTC'));
}

it('reads the QRIS merchant from the Pembayaran Ke field, not the city', function (): void {
    $p = (new BcaJournalParser())->parse(bcaMail("Status \n : \n Berhasil \n Tanggal Transaksi \n : \n 13 Nov 2026 19:02:22 \n Jenis Transaksi \n : \n Pembayaran QRIS \n Pembayaran Ke \n : \n Warkop akhir jaman \n Lokasi Merchant \n : \n Kota Bekasi, 17411, ID \n Total Bayar \n : \n IDR 5,000.00 \n RRN \n : \n 166446768 \n Nomor Referensi \n : \n 9527QRS1501776882 \n Mohon simpan email ini"));

    expect($p->merchant)->toBe('Warkop akhir jaman')
        ->and($p->amount)->toBe('5000.00')
        ->and($p->occurredAt)->toBe('2026-11-13')
        ->and($p->reference)->toBe('9527QRS1501776882')
        ->and($p->transactionType)->toBe('expense');
});

it('treats own pocket moves as transfers and skips failed ones', function (): void {
    $ok = (new BcaJournalParser())->parse(bcaMail('Status : Tambah Dana Poket Berhasil Tanggal Transaksi : 10 Des 2026 23:37:49 Poket Tujuan : Jajan Nominal : IDR 11,516.00 Jenis Transaksi : Transaksi Poket Nomor Referensi : 9527TPK1 Mohon simpan'));
    $failed = (new BcaJournalParser())->parse(bcaMail('Status : Tambah Dana Poket Gagal Alasan Gagal : Saldo tidak cukup. Tanggal Transaksi : 10 Des 2026 23:37:49 Nominal : IDR 1,000.00 Jenis Transaksi : Transaksi Poket'));

    expect($ok->transactionType)->toBe('transfer')
        ->and($ok->description)->toBe('Pindah ke Poket Jajan')
        ->and($failed)->toBeNull();
});

it('names virtual account payments after the product', function (): void {
    $p = (new BcaJournalParser())->parse(bcaMail('Status : Berhasil Tanggal Transaksi : 05 Des 2026 10:03:19 Jenis Transaksi : Transfer ke BCA Virtual Account Nama Perusahaan/Produk : PT AIRPAY INTERNATIONAL INDONE / SHOPEE Total Tagihan : IDR 343,630.00 Total Bayar : IDR 343,630.00 Keterangan : Kirim ke Fierzha Nomor Referensi : 9527TVA1 Mohon simpan'));

    $kredivo = (new BcaJournalParser())->parse(bcaMail('Status : Berhasil Tanggal Transaksi : 01 Des 2026 12:30:00 Jenis Transaksi : Transfer ke BCA Virtual Account Nama Perusahaan/Produk : PT KREDIVO FINANCE INDONESIA / KREDIVO  Tagihan Kredifazz : IDR 754,770.00 Total Bayar : IDR 754,770.00 Nomor Referensi : 9527TVA2 Mohon simpan'));

    expect($p->merchant)->toBe('Shopee')->and($p->amount)->toBe('343630.00')
        ->and($kredivo->merchant)->toBe('Kredivo')->and($kredivo->amount)->toBe('754770.00');
});

it('parses Jago payment receipts and incoming pocket money', function (): void {
    $p = (new JagoPaymentParser())->parse(NormalizedEmail::fromMessage('Jago <noreply@jago.com>', 'Kamu telah membayar ke Warkop WG💸', 'Ke Warkop WG 9360 Jumlah Rp 9.000', CarbonImmutable::now()));
    $inc = (new JagoPaymentParser())->parse(NormalizedEmail::fromMessage('Jago <noreply@jago.com>', 'Tambah Uang di Kantong Bersama', 'Halo Zen, SYAKIRA ELIANA TSABITA menambahkan Rp11.000 ke Kantong Tabungan Together .', CarbonImmutable::parse('2026-12-10 15:00', 'UTC')));

    expect($p->merchant)->toBe('Warkop WG')->and($p->amount)->toBe('9000.00')
        ->and($inc->transactionType)->toBe('income')
        ->and($inc->amount)->toBe('11000.00')
        ->and($inc->merchant)->toBe('Syakira Eliana Tsabita');
});

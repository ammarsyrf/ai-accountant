<?php

declare(strict_types=1);

use App\Domains\Ingestion\Parsers\BankAlertParser;
use App\Domains\Ingestion\Parsers\BcaJournalParser;
use App\Domains\Ingestion\Parsers\GojekReceiptParser;
use App\Domains\Ingestion\Parsers\NormalizedEmail;
use App\Domains\Ingestion\Services\EmailCategoryResolver;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Category;
use App\Domains\Transactions\Services\TransactionBootstrapper;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

it('extracts BI-FAST rail, admin fee, pending status, and refund/reversal in BcaJournalParser', function (): void {
    $parser = new BcaJournalParser();

    $bifast = NormalizedEmail::fromMessage(
        'BCA <bca@bca.co.id>',
        'Internet Transaction Journal',
        "Status : Berhasil\nTanggal Transaksi : 25 Des 2026 10:15:00\nJenis Transaksi : Transfer ke Bank Lain\nLayanan Transfer : BI-FAST\nNama Penerima : Budi Santoso\nNominal : IDR 250,000.00\nBiaya Admin : IDR 2,500.00\nNomor Referensi : BIFAST-20261225-001",
        CarbonImmutable::parse('2026-12-25 03:15:00 UTC'),
    );
    $parsedBiFast = $parser->parse($bifast);
    expect($parsedBiFast)->not->toBeNull()
        ->and($parsedBiFast?->description)->toContain('BI-FAST')
        ->and($parsedBiFast?->feeAmount)->toBe('2500.00')
        ->and($parsedBiFast?->paymentStatus)->toBe('paid')
        ->and($parsedBiFast?->reference)->toBe('BIFAST-20261225-001');

    $reversal = NormalizedEmail::fromMessage(
        'BCA <bca@bca.co.id>',
        'Internet Transaction Journal',
        "Status : Reversal Berhasil\nTanggal Transaksi : 25 Des 2026 11:00:00\nJenis Transaksi : Pengembalian Dana QRIS\nPembayaran Ke : Warung Maju\nNominal : IDR 45,000.00\nNomor Referensi : REV-001",
        CarbonImmutable::parse('2026-12-25 04:00:00 UTC'),
    );
    $parsedRev = $parser->parse($reversal);
    expect($parsedRev)->not->toBeNull()
        ->and($parsedRev?->transactionType)->toBe('refund')
        ->and($parsedRev?->direction)->toBe('credit')
        ->and($parsedRev?->paymentStatus)->toBe('refunded');

    $pending = NormalizedEmail::fromMessage(
        'BCA <bca@bca.co.id>',
        'Internet Transaction Journal',
        "Status : Dana Tertahan / Pending\nTanggal Transaksi : 25 Des 2026 12:00:00\nJenis Transaksi : Pembayaran QRIS\nPembayaran Ke : Kopi Senja\nTotal Bayar : IDR 28,000.00",
        CarbonImmutable::parse('2026-12-25 05:00:00 UTC'),
    );
    $parsedPending = $parser->parse($pending);
    expect($parsedPending)->not->toBeNull()
        ->and($parsedPending?->paymentStatus)->toBe('pending');
});

it('rejects unpaid bill notices in BankAlertParser and detects refund direction in GojekReceiptParser', function (): void {
    $bankParser = new BankAlertParser();
    $unpaidBill = NormalizedEmail::fromMessage(
        'Bank <alert@bank.co.id>',
        'Tagihan tersedia bulan Desember 2026',
        'Tagihan Anda sebesar Rp 1.500.000 jatuh tempo 31 Des 2026.',
        CarbonImmutable::parse('2026-12-25 01:00:00 UTC'),
    );
    expect($bankParser->supports($unpaidBill))->toBeFalse();

    $gojekParser = new GojekReceiptParser();
    $refund = NormalizedEmail::fromMessage(
        'Gojek <noreply@gojek.com>',
        'Refund berhasil untuk pesanan GoFood',
        'Pengembalian dana Rp 35.000 berhasil ke GoPay Anda. Order ID: GF-REF-1',
        CarbonImmutable::parse('2026-12-25 02:00:00 UTC'),
    );
    $parsedRefund = $gojekParser->parse($refund);
    expect($parsedRefund)->not->toBeNull()
        ->and($parsedRefund?->direction)->toBe('credit');
});

it('prioritizes owner user_rules over static regex rules without cross-owner leakage', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    app(TransactionBootstrapper::class)->bootstrapOwner($owner);
    app(TransactionBootstrapper::class)->bootstrapOwner($other);

    $ownerEntCat = Category::query()->firstOrCreate(
        ['user_id' => $owner->id, 'name' => 'Kopi Harian', 'category_type' => 'expense'],
        ['is_system' => false, 'is_active' => true],
    );
    $otherCat = Category::query()->firstOrCreate(
        ['user_id' => $other->id, 'name' => 'Other Secret', 'category_type' => 'expense'],
        ['is_system' => false, 'is_active' => true],
    );

    DB::table('user_rules')->insert([
        [
            'user_id' => $owner->id,
            'match_type' => 'merchant',
            'pattern' => 'indomaret',
            'category_id' => $ownerEntCat->id,
            'priority' => 10,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'user_id' => $other->id,
            'match_type' => 'merchant',
            'pattern' => 'spbu',
            'category_id' => $otherCat->id,
            'priority' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $resolver = app(EmailCategoryResolver::class);
    $transportId = Category::query()->forOwner($owner)->where('name', 'Transport')->value('id');

    expect($resolver->resolve($owner, TransactionType::Expense, 'INDOMARET POINT'))->toBe($ownerEntCat->id)
        ->and($resolver->resolve($owner, TransactionType::Expense, 'SPBU PERTAMINA'))->toBe($transportId);
});

<?php

declare(strict_types=1);

use App\Domains\Ingestion\Parsers\BankAlertParser;
use App\Domains\Ingestion\Parsers\EwalletReceiptParser;
use App\Domains\Ingestion\Parsers\NormalizedEmail;
use App\Domains\Ingestion\Parsers\ParserPipeline;

function email(string $from, string $subject, string $body, string $receivedAt = '2026-09-20'): NormalizedEmail
{
    return NormalizedEmail::fromMessage(
        $from,
        $subject,
        $body,
        Carbon\CarbonImmutable::parse($receivedAt.' 10:00:00', 'UTC'),
    );
}

it('parses an OCBC-style card alert into amount, merchant, card, and date', function (): void {
    $parser = new BankAlertParser();
    $mail = email(
        'notifikasi@ocbc.id',
        'Notifikasi Transaksi Kartu Kredit',
        "Transaksi Kartu Kredit -3079\nGOJEK - IDR 68,500.00\ntanggal 16/09/26",
    );

    expect($parser->supports($mail))->toBeTrue();

    $parsed = $parser->parse($mail);
    $payload = $parsed?->toExtractionResponse(BankAlertParser::class, 1)->rawPayload;

    expect($payload['amount'])->toBe('68500.00')
        ->and($payload['currency'])->toBe('IDR')
        ->and($payload['merchant'])->toBe('GOJEK')
        ->and($payload['transaction_date'])->toBe('2026-09-16')
        ->and($payload['payment_method'])->toBe('card -3079')
        ->and($payload['transaction_type'])->toBe('expense');
});

it('reads Indonesian thousand separators without a decimal point', function (): void {
    $parser = new BankAlertParser();
    $mail = email(
        'no-reply@bca.co.id',
        'Bukti Transfer',
        'Transfer keluar Rp 1.250.000 ke Toko Bangunan Jaya berhasil',
    );

    $payload = $parser->parse($mail)?->toExtractionResponse(BankAlertParser::class, 1)->rawPayload;

    expect($payload['amount'])->toBe('1250000.00');
});

it('parses a gopay receipt total and outlet name', function (): void {
    $parser = new EwalletReceiptParser();
    $mail = email(
        'no-reply@gopay.co.id',
        'Struk pesanan kamu',
        "GoFood\nMie Gacoan Kemang\n1 Mie Gacoan Lv 3 26.000\nTotal pembayaran Rp 68.500",
    );

    expect($parser->supports($mail))->toBeTrue();

    $payload = $parser->parse($mail)?->toExtractionResponse(EwalletReceiptParser::class, 1)->rawPayload;

    expect($payload['amount'])->toBe('68500.00')
        ->and($payload['merchant'])->toBe('Mie Gacoan Kemang')
        ->and($payload['transaction_type'])->toBe('expense');
});

it('treats incoming money as income rather than an expense', function (): void {
    $parser = new BankAlertParser();
    $mail = email(
        'no-reply@jenius.com',
        'Dana masuk',
        'Dana masuk IDR 2,500,000.00 dari PT Contoh Sejahtera',
    );

    $payload = $parser->parse($mail)?->toExtractionResponse(BankAlertParser::class, 1)->rawPayload;

    expect($payload['transaction_type'])->toBe('income')
        ->and($payload['amount'])->toBe('2500000.00');
});

it('does not treat a card-name "Kredit" as an incoming movement', function (): void {
    $parser = new BankAlertParser();
    $mail = email(
        'notifikasi@ocbc.id',
        'Notifikasi Transaksi Kartu Kredit',
        'Transaksi Kartu Kredit -3079\nINDOMARET - IDR 45,000.00',
    );

    $payload = $parser->parse($mail)?->toExtractionResponse(BankAlertParser::class, 1)->rawPayload;

    expect($payload['transaction_type'])->toBe('expense');
});

it('leaves the date null rather than guessing when the email has none', function (): void {
    $parser = new BankAlertParser();
    $mail = email(
        'no-reply@bca.co.id',
        'Transaksi Berhasil',
        'Pembayaran IDR 50,000.00 di Kedai Kopi',
    );

    $payload = $parser->parse($mail)?->toExtractionResponse(BankAlertParser::class, 1)->rawPayload;

    expect($payload['transaction_date'])->toBeNull();
});

it('selects the ewallet parser before the generic bank parser via the pipeline', function (): void {
    $pipeline = app(ParserPipeline::class);
    $mail = email(
        'no-reply@gopay.co.id',
        'Struk pesanan kamu',
        'Total pembayaran Rp 68.500',
    );

    $result = $pipeline->run($mail);

    expect($result)->not->toBeNull()
        // A sender-specific parser (Gojek/GoPay) may claim it; the generic bank one must not.
        ->and($result['parser_class'])->not->toBe(\App\Domains\Ingestion\Parsers\BankAlertParser::class)
        ->and($result['response']->rawPayload['amount'])->toBe('68500.00');
});

it('returns null from the pipeline for an email no template recognises', function (): void {
    $pipeline = app(ParserPipeline::class);
    $mail = email('friend@example.com', 'Lunch on Saturday?', 'Are you free this weekend?');

    expect($pipeline->run($mail))->toBeNull();
});

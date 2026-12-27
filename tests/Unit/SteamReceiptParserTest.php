<?php

declare(strict_types=1);

use App\Domains\Ingestion\Parsers\NormalizedEmail;
use App\Domains\Ingestion\Parsers\SteamReceiptParser;
use Carbon\CarbonImmutable;

function steamReceipt(string $total = '61 700'): NormalizedEmail
{
    return NormalizedEmail::fromMessage('Steam Support <noreply@steampowered.com>', 'Thank you for your Steam purchase!', "Hello user\nGame One\nSubtotal (excl. VAT): Rp 23 198\nVAT at 11%: Rp 2 552\nTotal: Rp 25 750\n\nGame Two Deluxe\nSubtotal (excl. VAT): Rp 32 387\nVAT at 11%: Rp 3 563\nTotal: Rp 35 950\nAccount name: user\nInvoice: 123456789012345\nDate issued: 7 Aug, 2026 @ 9:17pm WIB\nTotal: Rp 61 700\nYour total for this transaction: Rp {$total}", CarbonImmutable::parse('2026-08-07'));
}

it('extracts one Steam expense and separately preserves each game price', function (): void {
    $parser = new SteamReceiptParser;
    $email = steamReceipt();
    $parsed = $parser->parse($email);

    expect($parser->supports($email))->toBeTrue()
        ->and($parsed->amount)->toBe('61700.00')
        ->and($parsed->occurredAt)->toBe('2026-08-07')
        ->and($parsed->reference)->toBe('STEAM-123456789012345')
        ->and($parsed->lineItems)->toBe([
            ['name' => 'Game One', 'amount' => '25750.00', 'currency' => 'IDR'],
            ['name' => 'Game Two Deluxe', 'amount' => '35950.00', 'currency' => 'IDR'],
        ])
        ->and($parser->parse(steamReceipt('61 701')))->toBeNull();
});

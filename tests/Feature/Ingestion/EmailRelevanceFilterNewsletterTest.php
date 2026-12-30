<?php

declare(strict_types=1);

use App\Domains\Ingestion\DTOs\FetchedEmailMessage;
use App\Domains\Ingestion\Services\EmailRelevanceFilter;
use Carbon\CarbonImmutable;

it('rejects Stockbit Snips and newsletter emails from registered providers while keeping transactional emails', function (): void {
    $filter = new EmailRelevanceFilter;

    $newsletter = new FetchedEmailMessage(
        externalMessageId: 'snips-1',
        threadId: null,
        sender: 'Stockbit Snips <snips@stockbit.com>',
        subject: 'MSCI Disebut Syaratkan Indonesia Pelarasan Pelanggar Pasar Modal',
        snippet: 'IHSG turun -0,82%. EXCL Berencana Buyback Saham Rp 140.',
        body: 'maintenance serta gangguan pasokan gas dari Perusahaan Gas',
        receivedAt: CarbonImmutable::now(),
    );

    $realTrade = new FetchedEmailMessage(
        externalMessageId: 'trade-1',
        threadId: null,
        sender: 'Stockbit <noreply@stockbit.com>',
        subject: 'Konfirmasi Transaksi Beli Saham',
        snippet: 'Total pembelian Rp 1.000.000',
        body: 'Order confirmation',
        receivedAt: CarbonImmutable::now(),
    );

    $promoWithReceiptSubject = new FetchedEmailMessage(
        externalMessageId: 'promo-receipt',
        threadId: null,
        sender: 'newsletter@stockbit.com',
        subject: 'Dividend Payout Statement',
        snippet: 'Dividen masuk Rp 50.000',
        body: null,
        receivedAt: CarbonImmutable::now(),
    );

    expect($filter->isRelevant($newsletter))->toBeFalse()
        ->and($filter->isRelevant($realTrade))->toBeTrue()
        ->and($filter->isRelevant($promoWithReceiptSubject))->toBeTrue();
});

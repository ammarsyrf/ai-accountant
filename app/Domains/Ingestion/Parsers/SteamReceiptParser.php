<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Parsers;

use Carbon\CarbonImmutable;
use Throwable;

final class SteamReceiptParser extends AbstractTemplateParser
{
    public function slug(): string
    {
        return 'steam';
    }

    public function supports(NormalizedEmail $email): bool
    {
        return $email->senderDomain() === 'steampowered.com'
            && preg_match('/thank you for your steam purchase/i', $email->subject) === 1;
    }

    public function parse(NormalizedEmail $email): ?ParsedTransaction
    {
        $text = str_replace("\r", '', $email->text);
        if (! preg_match('/Your total for this transaction:\s*Rp\s*([0-9][0-9 .]*)/i', $text, $totalMatch)
            || ! preg_match('/\bInvoice:\s*(\d{5,40})\b/i', $text, $invoice)
            || ! preg_match('/\bDate issued:\s*(\d{1,2}\s+[A-Za-z]{3,9},?\s+\d{4})/i', $text, $date)) {
            return null;
        }
        $total = $this->normalizeAmount($totalMatch[1], 'IDR');
        if ($total === null || ! preg_match_all('/^([^\n]+)\n\s*Subtotal\s*\(excl\.\s*VAT\):[^\n]*\n\s*VAT[^\n]*\n\s*Total:\s*Rp\s*([0-9][0-9 .]*)/mi', $text, $matches, PREG_SET_ORDER)) {
            return null;
        }

        $lineItems = [];
        $sum = '0.00';
        foreach ($matches as $match) {
            $amount = $this->normalizeAmount($match[2], 'IDR');
            $name = trim($match[1]);
            if ($amount === null || $name === '' || mb_strlen($name) > 255) {
                return null;
            }
            $lineItems[] = ['name' => $name, 'amount' => $amount, 'currency' => 'IDR'];
            $sum = bcadd($sum, $amount, 2);
        }
        if (bccomp($sum, $total, 2) !== 0) {
            return null;
        }
        try {
            $issued = CarbonImmutable::parse($date[1])->toDateString();
        } catch (Throwable) {
            return null;
        }

        return new ParsedTransaction(
            amount: $total, currency: 'IDR', merchant: 'Steam', occurredAt: $issued,
            reference: 'STEAM-'.$invoice[1], description: 'Pembelian Steam',
            transactionType: 'expense', lineItems: $lineItems,
        );
    }
}

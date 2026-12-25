<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Parsers;

/**
 * Generic bank transaction-notification parser. Deliberately sender-agnostic:
 * it is selected only for domains registered in config('ingestion.provider_domains'),
 * then relies on the common shape Indonesian bank alerts share
 * ("... merchant ... IDR 68.500 ... tanggal 16/09/26 ... kartu -3079").
 */
final class BankAlertParser extends AbstractTemplateParser
{
    /** @var list<string> */
    private const IDENTIFIER_HINTS = [
        'notifikasi transaksi',
        'transaksi kartu',
        'mutasi rekening',
        'kartu kredit',
        'transaksi berhasil',
        'bukti transfer',
        'pesan transaksi',
        'debit card',
        'credit card',
        'kartu debit',
    ];

    public function slug(): string
    {
        return 'bank';
    }

    public function supports(NormalizedEmail $email): bool
    {
        $subjectLower = strtolower($email->subject);
        if (preg_match('/limit baru|optimalisasi|pemeliharaan|promo|diskon|newsletter|weekly|reminder|staycation|penutupan|tagihan tersedia|jatuh tempo|belum dibayar|invoice issued|tagihan bulan/i', $subjectLower) === 1) {
            return false;
        }

        $haystack = $subjectLower.' '.strtolower($email->text);

        if ($haystack === ' ') {
            return false;
        }

        foreach (self::IDENTIFIER_HINTS as $hint) {
            if (str_contains($haystack, $hint)) {
                return true;
            }
        }

        // A currency-marked amount next to an instrument hint is enough even
        // when the subject wording is unfamiliar.
        return $this->extractCurrencyAmount($email->text) !== null
            && $this->extractLast4($email->text) !== null;
    }

    public function parse(NormalizedEmail $email): ?ParsedTransaction
    {
        $haystack = $email->subject."\n".$email->text;

        $money = $this->extractCurrencyAmount($haystack);
        if ($money === null) {
            return null;
        }

        $merchant = $this->extractMerchantBeforeCurrency($email->text)
            ?? $this->extractMerchantLabeled($email->text);

        $last4 = $this->extractLast4($haystack);
        $date = $this->parseDate($haystack, $email->receivedAt);
        $reference = $this->extractReference($haystack);
        $direction = $this->detectDirection($haystack);

        return new ParsedTransaction(
            amount: $money['amount'],
            currency: $money['currency'],
            merchant: $merchant,
            occurredAt: $date,
            last4: $last4,
            direction: $direction,
            reference: $reference,
            description: $merchant ?? mb_substr($email->subject !== '' ? $email->subject : 'Bank transaction', 0, 200),
            confidence: $merchant !== null ? 0.9 : 0.75,
        );
    }
}

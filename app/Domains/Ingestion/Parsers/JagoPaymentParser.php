<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Parsers;

/** Jago payment receipts and incoming shared-pocket/transfer notifications. */
final class JagoPaymentParser extends AbstractTemplateParser
{
    public function slug(): string
    {
        return 'jago-payment';
    }

    public function supports(NormalizedEmail $email): bool
    {
        return str_ends_with($email->senderDomain(), 'jago.com')
            && preg_match('/telah membayar ke|tambah uang di kantong|menerima uang|uang masuk/i', $email->subject) === 1;
    }

    public function parse(NormalizedEmail $email): ?ParsedTransaction
    {
        if (preg_match('/tambah uang di kantong|menerima uang|uang masuk/i', $email->subject) === 1) {
            return $this->parseIncome($email);
        }

        if (preg_match('/membayar ke\s+(.+)$/iu', $email->subject, $s) !== 1
            || preg_match('/Jumlah\s+Rp\.?\s*([0-9][0-9.,]*)/i', $email->text, $a) !== 1) {
            return null;
        }
        $amount = $this->normalizeAmount($a[1], 'IDR');
        if ($amount === null) {
            return null;
        }
        $merchant = trim((string) preg_replace('/[^\p{L}\p{N} .&\'\-]/u', '', $s[1]));

        return new ParsedTransaction(
            amount: $this->toMinorUnits($amount, 'IDR'),
            currency: 'IDR',
            merchant: $merchant,
            occurredAt: $email->receivedAt->setTimezone('Asia/Jakarta')->toDateString(),
            description: 'Bayar '.$merchant,
            paymentMethod: 'Jago',
            confidence: 0.95,
            transactionType: 'expense',
        );
    }

    private function parseIncome(NormalizedEmail $email): ?ParsedTransaction
    {
        $flat = trim((string) preg_replace('/\s+/u', ' ', $email->text));
        $date = $email->receivedAt->setTimezone('Asia/Jakarta')->toDateString();

        // "SYAKIRA ELIANA TSABITA menambahkan Rp11.000 ke Kantong Tabungan Together."
        if (preg_match('/Halo\s+[^,]+,\s*([A-Z][A-Za-z .&\'\-]+?)\s+menambahkan\s+(?:Rp\.?|IDR)\s*([0-9][0-9.,]*)\s+ke\s+Kantong\s+([^.\n]+)/iu', $flat, $m) === 1) {
            $amount = $this->normalizeAmount($m[2], 'IDR');
            if ($amount === null) {
                return null;
            }
            $sender = ucwords(strtolower(trim($m[1])));
            $pocket = trim($m[3]);

            return new ParsedTransaction(
                amount: $this->toMinorUnits($amount, 'IDR'),
                currency: 'IDR',
                merchant: $sender,
                occurredAt: $date,
                direction: 'credit',
                description: "Dana Masuk Kantong {$pocket} ({$sender})",
                paymentMethod: 'Jago',
                confidence: 0.95,
                transactionType: 'income',
            );
        }

        // Generic Jago incoming transfer fallback
        if (preg_match('/(?:Rp\.?|IDR)\s*([0-9][0-9.,]*)/i', $flat, $a) !== 1) {
            return null;
        }
        $amount = $this->normalizeAmount($a[1], 'IDR');
        if ($amount === null) {
            return null;
        }

        return new ParsedTransaction(
            amount: $this->toMinorUnits($amount, 'IDR'),
            currency: 'IDR',
            merchant: 'Bank Jago',
            occurredAt: $date,
            direction: 'credit',
            description: mb_substr($email->subject, 0, 200),
            paymentMethod: 'Jago',
            confidence: 0.85,
            transactionType: 'income',
        );
    }
}

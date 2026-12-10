<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Parsers\Concerns;

use Carbon\CarbonImmutable;

trait ParsesAmounts
{
    /**
     * Interpret a numeric token the way Indonesian financial emails write it:
     * "68,500.00" (comma=thousands, dot=decimals) and "68.500" / "68.500,00"
     * (dot=thousands, comma=decimals) must both resolve to 68500.
     */
    protected function normalizeAmount(string $raw, string $currency): ?string
    {
        $clean = preg_replace('/[^0-9.,]/', '', $raw);
        if ($clean === null || $clean === '') {
            return null;
        }

        $lastDot = strrpos($clean, '.');
        $lastComma = strrpos($clean, ',');

        if ($lastDot !== false && $lastComma !== false) {
            // Both present: whichever comes last is the decimal separator.
            if ($lastComma > $lastDot) {
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                $clean = str_replace(',', '', $clean);
            }
        } elseif ($lastComma !== false) {
            // Only commas: a single comma with 1-2 trailing digits is decimal,
            // otherwise it groups thousands.
            $decimals = strlen($clean) - $lastComma - 1;
            $clean = ($decimals > 0 && $decimals <= 2)
                ? str_replace(',', '.', $clean)
                : str_replace(',', '', $clean);
        } elseif ($lastDot !== false) {
            $decimals = strlen($clean) - $lastDot - 1;
            if ($decimals === 3 && $this->everyGroupIsThree($clean, '.')) {
                $clean = str_replace('.', '', $clean);
            } elseif ($decimals > 2) {
                $clean = str_replace('.', '', $clean);
            }
        }

        if (! is_numeric($clean)) {
            return null;
        }

        $normalized = bcadd($clean, '0', 2);
        if (bccomp($normalized, '0', 2) <= 0) {
            return null;
        }

        return $normalized;
    }

    private function everyGroupIsThree(string $number, string $separator): bool
    {
        $groups = explode($separator, $number);
        if (count($groups) < 2) {
            return false;
        }

        foreach (array_slice($groups, 1) as $group) {
            if (strlen($group) !== 3) {
                return false;
            }
        }

        return true;
    }

    /**
     * Bank notifications often omit the year or use a 2-digit form. Prefer the
     * date nearest the email's arrival so a "16/09" alert lands in the right year.
     */
    protected function parseDate(string $raw, CarbonImmutable $receivedAt): ?string
    {
        if (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $raw, $m) === 1) {
            return $this->validDate((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        if (preg_match('/\b(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})\b/', $raw, $m) === 1) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
            if ($year < 100) {
                $year += 2000;
            }

            return $this->validDate($year, $month, $day);
        }

        if (preg_match('/\b(\d{1,2})[\/\-](\d{1,2})\b/', $raw, $m) === 1) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $candidate = $this->validDate((int) $receivedAt->year, $month, $day);
            if ($candidate === null) {
                return null;
            }

            // A date far in the future means the alert belongs to last year.
            $parsed = CarbonImmutable::createFromFormat('Y-m-d', $candidate, 'UTC');
            if ($parsed !== false && $parsed->gt($receivedAt->addDays(45))) {
                return $this->validDate((int) $receivedAt->year - 1, $month, $day);
            }

            return $candidate;
        }

        return null;
    }

    private function validDate(int $year, int $month, int $day): ?string
    {
        if ($year < 2000 || $year > 2100 || ! checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    protected function toMinorUnits(string $amount, string $currency): string
    {
        if ($currency === 'IDR') {
            return bcadd($amount, '0', 2);
        }

        return bcmul($amount, '1', 2);
    }
}

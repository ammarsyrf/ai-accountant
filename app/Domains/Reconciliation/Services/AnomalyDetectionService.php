<?php

declare(strict_types=1);

namespace App\Domains\Reconciliation\Services;

use App\Domains\AI\Models\ExtractionItem;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use App\Support\Money\MoneyDecimal;

/**
 * Read-only financial anomaly detector using exact decimal arithmetic.
 * Never mutates transactions or posts journal entries.
 */
final class AnomalyDetectionService
{
    /**
     * @return list<array{key: string, type: string, severity: string, message: string, transaction_ids: list<int>, amount?: string}>
     */
    public function detectForOwner(User $owner): array
    {
        $txns = Transaction::query()
            ->forOwner($owner)
            ->whereNotIn('status', [TransactionStatus::Excluded->value, TransactionStatus::Reversed->value])
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        $anomalies = [];

        // 1. Duplicate charge detection (same account, date, amount, currency, description).
        $groups = $txns->groupBy(static fn (Transaction $t): string => implode('|', [
            (string) ($t->financial_account_id ?? 'none'),
            $t->transaction_date->toDateString(),
            (string) $t->amount,
            $t->currency_code,
            mb_strtolower(trim((string) $t->description)),
        ]));

        foreach ($groups as $group) {
            if ($group->count() < 2) {
                continue;
            }
            /** @var Transaction $first */
            $first = $group->first();
            $anomalies[] = [
                'type' => 'duplicate_charge',
                'severity' => 'medium',
                'message' => "Terdeteksi {$group->count()} transaksi identik pada {$first->transaction_date->toDateString()} ({$first->currency_code} {$first->amount}).",
                'transaction_ids' => $group->pluck('id')->values()->all(),
                'amount' => (string) $first->amount,
            ];
        }

        // 2. Unusual expense amount (> 3x average across >= 5 expenses).
        $expenses = $txns->where('transaction_type', TransactionType::Expense)->values();
        if ($expenses->count() >= 5) {
            $sum = MoneyDecimal::zero();
            foreach ($expenses as $exp) {
                $sum = $sum->plus(MoneyDecimal::of((string) $exp->amount));
            }
            $avgMinor = bcdiv($sum->toDatabaseString(), (string) $expenses->count(), 2);
            $threshold = MoneyDecimal::of(bcmul($avgMinor, '3', 2));

            foreach ($expenses as $exp) {
                $amt = MoneyDecimal::of((string) $exp->amount);
                if ($amt->compareTo($threshold) > 0) {
                    $anomalies[] = [
                        'type' => 'unusual_amount',
                        'severity' => 'low',
                        'message' => "Nominal {$exp->currency_code} {$exp->amount} jauh di atas rata-rata pengeluaran ({$avgMinor}).",
                        'transaction_ids' => [$exp->id],
                        'amount' => (string) $exp->amount,
                    ];
                }
            }
        }

        $dismissed = is_array($owner->preferences['dismissed_anomalies'] ?? null) ? $owner->preferences['dismissed_anomalies'] : [];

        return collect($anomalies)->map(static function (array $anomaly): array {
            $ids = $anomaly['transaction_ids'];
            sort($ids, SORT_NUMERIC);
            $anomaly['key'] = $anomaly['type'].':'.hash('sha256', implode(',', $ids));

            return $anomaly;
        })->reject(static fn (array $anomaly): bool => in_array($anomaly['key'], $dismissed, true))->values()->all();
    }

    /**
     * Compare expected ending balance (opening + inflows - outflows) against an imported statement balance.
     *
     * @return array{expected: string, statement: string, difference: string, matched: bool}
     */
    public function checkStatementBalance(
        string $openingBalance,
        string $inflows,
        string $outflows,
        string $statementEndingBalance,
    ): array {
        $expected = MoneyDecimal::of($openingBalance)
            ->plus(MoneyDecimal::of($inflows))
            ->minus(MoneyDecimal::of($outflows));
        $statement = MoneyDecimal::of($statementEndingBalance);
        $diff = $statement->minus($expected);

        return [
            'expected' => $expected->toDatabaseString(),
            'statement' => $statement->toDatabaseString(),
            'difference' => $diff->toDatabaseString(),
            'matched' => $diff->isZero(),
        ];
    }

    /**
     * Detect balance discontinuities across ordered ExtractionItems that contain balance_after.
     *
     * @param  iterable<ExtractionItem>  $items
     * @return list<array{from_item_id: int, to_item_id: int, expected_balance: string, actual_balance: string, difference: string}>
     */
    public function detectBalanceDiscontinuities(iterable $items): array
    {
        $issues = [];
        $prevBalance = null;
        $prevItemId = null;

        foreach ($items as $item) {
            $rawBal = $item->raw_item_json['balance_after'] ?? null;
            if ($rawBal === null || $rawBal === '' || $item->amount === null) {
                continue;
            }

            $actual = MoneyDecimal::of((string) $rawBal);
            if ($prevBalance !== null && $prevItemId !== null) {
                $delta = MoneyDecimal::of((string) $item->amount);
                $isCredit = in_array($item->transaction_type, ['income', 'refund'], true);
                $expected = $isCredit ? $prevBalance->plus($delta) : $prevBalance->minus($delta);
                $diff = $actual->minus($expected);

                if (! $diff->isZero()) {
                    $issues[] = [
                        'from_item_id' => $prevItemId,
                        'to_item_id' => $item->id,
                        'expected_balance' => $expected->toDatabaseString(),
                        'actual_balance' => $actual->toDatabaseString(),
                        'difference' => $diff->toDatabaseString(),
                    ];
                }
            }

            $prevBalance = $actual;
            $prevItemId = $item->id;
        }

        return $issues;
    }
}

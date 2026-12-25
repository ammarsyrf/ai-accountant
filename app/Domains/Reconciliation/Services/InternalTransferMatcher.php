<?php

declare(strict_types=1);

namespace App\Domains\Reconciliation\Services;

use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Matches outgoing/incoming transactions between two distinct owned financial accounts
 * so internal transfers (BI-FAST, RTGS, SKN, e-wallet top-ups) are not double-counted
 * as external income/expense. Never mutates posted journals.
 */
final class InternalTransferMatcher
{
    /**
     * @return list<array{outgoing_id: int, incoming_id: int, amount: string, currency: string, day_diff: int}>
     */
    public function findCandidates(User $owner, int $dayWindow = 2): array
    {
        $txns = Transaction::query()
            ->forOwner($owner)
            ->whereNotNull('financial_account_id')
            ->whereNull('linked_transaction_id')
            ->whereNotIn('status', [TransactionStatus::Excluded->value, TransactionStatus::Reversed->value])
            ->whereIn('transaction_type', [TransactionType::Expense->value, TransactionType::Income->value])
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        $outgoing = $txns->where('transaction_type', TransactionType::Expense)->values();
        $incoming = $txns->where('transaction_type', TransactionType::Income)->values();

        $usedIncomingIds = [];
        $pairs = [];

        foreach ($outgoing as $out) {
            $outAmount = MoneyDecimal::of((string) $out->amount);

            foreach ($incoming as $in) {
                if (isset($usedIncomingIds[$in->id])) {
                    continue;
                }

                // Must be two distinct owned accounts, exact same amount & currency.
                if ($out->financial_account_id === $in->financial_account_id) {
                    continue;
                }
                if ($out->currency_code !== $in->currency_code) {
                    continue;
                }
                if ($outAmount->compareTo(MoneyDecimal::of((string) $in->amount)) !== 0) {
                    continue;
                }

                $dayDiff = (int) abs($out->transaction_date->diffInDays($in->transaction_date, false));
                if ($dayDiff > $dayWindow) {
                    continue;
                }

                $usedIncomingIds[$in->id] = true;
                $pairs[] = [
                    'outgoing_id' => $out->id,
                    'incoming_id' => $in->id,
                    'amount' => $outAmount->toDatabaseString(),
                    'currency' => $out->currency_code,
                    'day_diff' => $dayDiff,
                ];
                break;
            }
        }

        return $pairs;
    }

    /**
     * Explicitly link an owner-confirmed unposted pair as an internal transfer.
     * Posted or reversed transactions are never modified directly.
     */
    public function linkUnpostedPair(User $owner, Transaction $outgoing, Transaction $incoming): bool
    {
        if (! $outgoing->isOwnedBy($owner) || ! $incoming->isOwnedBy($owner)) {
            return false;
        }
        if ($outgoing->financial_account_id === null || $incoming->financial_account_id === null) {
            return false;
        }
        if ($outgoing->financial_account_id === $incoming->financial_account_id) {
            return false;
        }
        if (in_array($outgoing->status, [TransactionStatus::Posted, TransactionStatus::Reversed], true)
            || in_array($incoming->status, [TransactionStatus::Posted, TransactionStatus::Reversed], true)) {
            return false;
        }

        return DB::transaction(function () use ($outgoing, $incoming): bool {
            $outgoing->forceFill([
                'transaction_type' => TransactionType::Transfer,
                'destination_financial_account_id' => $incoming->financial_account_id,
                'linked_transaction_id' => $incoming->id,
            ])->save();

            $incoming->forceFill([
                'transaction_type' => TransactionType::Transfer,
                'linked_transaction_id' => $outgoing->id,
            ])->save();

            return true;
        });
    }
}

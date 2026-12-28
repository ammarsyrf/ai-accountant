<?php

declare(strict_types=1);

namespace App\Domains\Planning\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ManualBillService
{
    /** @return list<array<string, mixed>> */
    public function forOwner(User $owner): array
    {
        $bills = DB::table('manual_bills')->where('user_id', $owner->id)->orderBy('id')->get();
        $payments = DB::table('manual_bill_payments')->whereIn('manual_bill_id', $bills->pluck('id'))->get()->groupBy('manual_bill_id');
        $amounts = DB::table('manual_bill_amounts')->whereIn('manual_bill_id', $bills->pluck('id'))->get()->groupBy('manual_bill_id');

        return $bills->map(static function (object $bill) use ($payments, $amounts): array {
            $paid = ($payments->get($bill->id) ?? collect())->pluck('cycle')->map(static fn ($cycle): int => (int) $cycle)->all();
            $cycleAmounts = ($amounts->get($bill->id) ?? collect())->pluck('amount', 'cycle')->all();
            $first = CarbonImmutable::parse($bill->first_due_date, 'Asia/Jakarta');
            $isInstallment = $bill->bill_type === 'installment';
            $maxCycle = $isInstallment ? (int) $bill->installments : min(65535, max($paid ?: [0]) + 12);
            $cycles = [];
            for ($cycle = 1; $cycle <= $maxCycle; $cycle++) {
                $month = $first->startOfMonth()->addMonthsNoOverflow($cycle - 1);
                $date = $month->day(min($first->day, $month->daysInMonth));
                $cycles[] = ['cycle' => $cycle, 'due_date' => $date->toDateString(), 'paid' => in_array($cycle, $paid, true), 'amount' => isset($cycleAmounts[$cycle]) ? (string) $cycleAmounts[$cycle] : null];
            }
            $remaining = array_values(array_filter($cycles, static fn (array $cycle): bool => ! $cycle['paid']));

            return [
                'id' => (int) $bill->id,
                'name' => (string) $bill->name,
                'amount' => (string) $bill->amount,
                'bill_type' => (string) $bill->bill_type,
                'is_active' => (bool) $bill->is_active,
                'reminder_days' => (int) $bill->reminder_days,
                'first_due_date' => (string) $bill->first_due_date,
                'installments' => $isInstallment ? (int) $bill->installments : null,
                'remaining' => $isInstallment ? count($remaining) : null,
                'next_due' => $bill->is_active ? ($remaining[0]['due_date'] ?? null) : null,
                'next_cycle' => $bill->is_active ? ($remaining[0]['cycle'] ?? null) : null,
                'next_amount' => $remaining[0]['amount'] ?? null,
                'cycles' => $cycles,
            ];
        })->all();
    }

    public function markPaid(User $owner, int $billId, int $cycle): void
    {
        DB::transaction(static function () use ($owner, $billId, $cycle): void {
            $bill = DB::table('manual_bills')->where('user_id', $owner->id)->where('id', $billId)->lockForUpdate()->first();
            abort_if($bill === null, 404);
            abort_if(! $bill->is_active || $cycle < 1 || ($bill->bill_type === 'installment' && $cycle > (int) $bill->installments) || $cycle > 65535, 422);
            $paid = DB::table('manual_bill_payments')->where('manual_bill_id', $billId)->pluck('cycle')->map(static fn ($value): int => (int) $value)->all();
            if (in_array($cycle, $paid, true)) {
                return;
            }
            $next = 1;
            while (in_array($next, $paid, true)) {
                $next++;
            }
            abort_if($cycle !== $next, 422);
            DB::table('manual_bill_payments')->insertOrIgnore([
                'manual_bill_id' => $billId, 'cycle' => $cycle, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public function undoPaid(User $owner, int $billId, int $cycle): void
    {
        DB::transaction(static function () use ($owner, $billId, $cycle): void {
            $bill = DB::table('manual_bills')->where('user_id', $owner->id)->where('id', $billId)->lockForUpdate()->first();
            abort_if($bill === null, 404);
            abort_if($cycle < 1 || ($bill->bill_type === 'installment' && $cycle > (int) $bill->installments) || $cycle > 65535, 422);
            DB::table('manual_bill_payments')->where('manual_bill_id', $billId)->where('cycle', $cycle)->delete();
        });
    }
}

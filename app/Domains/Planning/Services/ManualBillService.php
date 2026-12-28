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

        return $bills->map(static function (object $bill) use ($payments): array {
            $paid = ($payments->get($bill->id) ?? collect())->pluck('cycle')->map(static fn ($cycle): int => (int) $cycle)->all();
            $first = CarbonImmutable::parse($bill->first_due_date, 'Asia/Jakarta');
            $cycles = [];
            for ($cycle = 1; $cycle <= (int) $bill->installments; $cycle++) {
                $month = $first->startOfMonth()->addMonthsNoOverflow($cycle - 1);
                $date = $month->day(min($first->day, $month->daysInMonth));
                $cycles[] = ['cycle' => $cycle, 'due_date' => $date->toDateString(), 'paid' => in_array($cycle, $paid, true)];
            }
            $remaining = array_values(array_filter($cycles, static fn (array $cycle): bool => ! $cycle['paid']));

            return [
                'id' => (int) $bill->id,
                'name' => (string) $bill->name,
                'amount' => (string) $bill->amount,
                'first_due_date' => (string) $bill->first_due_date,
                'installments' => (int) $bill->installments,
                'remaining' => count($remaining),
                'next_due' => $remaining[0]['due_date'] ?? null,
                'next_cycle' => $remaining[0]['cycle'] ?? null,
                'cycles' => $cycles,
            ];
        })->all();
    }

    public function markPaid(User $owner, int $billId, int $cycle): void
    {
        DB::transaction(static function () use ($owner, $billId, $cycle): void {
            $bill = DB::table('manual_bills')->where('user_id', $owner->id)->where('id', $billId)->lockForUpdate()->first();
            abort_if($bill === null, 404);
            abort_if($cycle < 1 || $cycle > (int) $bill->installments, 422);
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
            abort_if($cycle < 1 || $cycle > (int) $bill->installments, 422);
            DB::table('manual_bill_payments')->where('manual_bill_id', $billId)->where('cycle', $cycle)->delete();
        });
    }
}

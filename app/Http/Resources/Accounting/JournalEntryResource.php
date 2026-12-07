<?php

declare(strict_types=1);

namespace App\Http\Resources\Accounting;

use App\Domains\Accounting\Models\JournalEntry;
use App\Support\Money\MoneyDecimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JournalEntry */
final class JournalEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $totalDebit = MoneyDecimal::zero();
        $totalCredit = MoneyDecimal::zero();

        if ($this->relationLoaded('lines')) {
            foreach ($this->lines as $line) {
                $totalDebit = $totalDebit->plus(MoneyDecimal::of((string) $line->debit));
                $totalCredit = $totalCredit->plus(MoneyDecimal::of((string) $line->credit));
            }
        }

        return [
            'id' => $this->id,
            'accounting_period_id' => $this->accounting_period_id,
            'period_name' => $this->whenLoaded('period', fn () => $this->period?->name),
            'transaction_id' => $this->transaction_id,
            'entry_number' => $this->entry_number,
            'entry_date' => $this->entry_date->toDateString(),
            'currency_code' => $this->currency_code,
            'description' => $this->description,
            'status' => $this->status->value,
            'idempotency_key' => $this->idempotency_key,
            'reversal_of_id' => $this->reversal_of_id,
            'reversal_reason' => $this->reversal_reason,
            'total_debit' => $totalDebit->toDatabaseString(),
            'total_credit' => $totalCredit->toDatabaseString(),
            'posted_at' => $this->posted_at?->toIso8601String(),
            'reversed_at' => $this->reversed_at?->toIso8601String(),
            'lines' => $this->whenLoaded(
                'lines',
                fn () => JournalLineResource::collection($this->lines)->resolve($request),
                [],
            ),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources\Transactions;

use App\Domains\Transactions\Models\Transaction;
use App\Http\Resources\Accounting\JournalEntryResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Transaction */
final class TransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'financial_account_id' => $this->financial_account_id,
            'financial_account_name' => $this->whenLoaded('financialAccount', fn () => $this->financialAccount?->name),
            'destination_financial_account_id' => $this->destination_financial_account_id,
            'destination_financial_account_name' => $this->whenLoaded(
                'destinationFinancialAccount',
                fn () => $this->destinationFinancialAccount?->name,
            ),
            'category_id' => $this->category_id,
            'category_name' => $this->whenLoaded('category', fn () => $this->category?->name),
            'merchant_id' => $this->merchant_id,
            'merchant_name' => $this->whenLoaded('merchant', fn () => $this->merchant?->name),
            'transaction_type' => $this->transaction_type->value,
            'transaction_date' => $this->transaction_date->toDateString(),
            'description' => $this->description,
            'amount' => (string) $this->amount,
            'currency_code' => $this->currency_code,
            'status' => $this->status->value,
            'external_reference' => $this->external_reference,
            'notes' => $this->notes,
            'sources' => $this->whenLoaded(
                'sources',
                fn () => TransactionSourceResource::collection($this->sources)->resolve($request),
                [],
            ),
            'journal_entries' => $this->whenLoaded(
                'journalEntries',
                fn () => JournalEntryResource::collection($this->journalEntries)->resolve($request),
                [],
            ),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources\Transactions;

use App\Domains\Accounting\Services\FxRateService;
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
        $user = $request->user();
        $baseCurrency = $user !== null
            ? (string) (($user->preferences['base_currency'] ?? null) ?: config('accountant.base_currency', 'IDR'))
            : (string) config('accountant.base_currency', 'IDR');

        $txCurrency = strtoupper((string) $this->currency_code);
        $txDate = $this->transaction_date->toDateString();
        $convertedAmount = (string) $this->amount;
        $fxRate = '1.000000';
        $fxRateDate = $txDate;
        $fxUnavailable = false;

        if ($txCurrency !== strtoupper($baseCurrency)) {
            $conversion = app(FxRateService::class)->convert((string) $this->amount, $txCurrency, $baseCurrency, $txDate);
            if ($conversion === null) {
                $convertedAmount = null;
                $fxRate = null;
                $fxRateDate = null;
                $fxUnavailable = true;
            } else {
                $convertedAmount = $conversion['converted_amount'];
                $fxRate = $conversion['rate'];
                $fxRateDate = $conversion['rate_date'];
            }
        }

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
            'transaction_date' => $txDate,
            'description' => $this->description,
            'amount' => (string) $this->amount,
            'currency_code' => $this->currency_code,
            'base_currency' => $baseCurrency,
            'converted_amount' => $convertedAmount,
            'fx_rate' => $fxRate,
            'fx_rate_date' => $fxRateDate,
            'fx_unavailable' => $fxUnavailable,
            'status' => $this->status->value,
            'external_reference' => $this->external_reference,
            'notes' => $this->notes,
            'line_items' => $this->whenLoaded('sources', function () use ($user): array {
                foreach ($this->sources as $source) {
                    $item = $source->source_type === 'extraction_item' && $source->relationLoaded('extractionItem') ? $source->extractionItem : null;
                    if ($item !== null && $item->user_id === $user?->id && $item->relationLoaded('extractionResult') && $item->extractionResult?->model === 'template:SteamReceiptParser:v1') {
                        return is_array($item->raw_item_json['line_items'] ?? null) ? $item->raw_item_json['line_items'] : [];
                    }
                }

                return [];
            }, []),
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

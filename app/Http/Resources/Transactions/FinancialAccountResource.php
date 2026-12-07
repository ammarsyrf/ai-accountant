<?php

declare(strict_types=1);

namespace App\Http\Resources\Transactions;

use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Services\FinancialAccountService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FinancialAccount */
final class FinancialAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ledgerBalance = app(FinancialAccountService::class)->computeLedgerBalance($this->resource);

        return [
            'id' => $this->id,
            'chart_of_account_id' => $this->chart_of_account_id,
            'name' => $this->name,
            'institution' => $this->institution,
            'account_type' => $this->account_type->value,
            'account_number_masked' => $this->account_number_masked,
            'currency_code' => $this->currency_code,
            'opening_balance' => (string) $this->opening_balance,
            'opening_balance_date' => $this->opening_balance_date?->toDateString(),
            'ledger_balance' => $ledgerBalance->toDatabaseString(),
            'is_active' => $this->is_active,
        ];
    }
}

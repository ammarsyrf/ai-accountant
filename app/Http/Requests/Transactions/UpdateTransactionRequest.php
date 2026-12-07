<?php

declare(strict_types=1);

namespace App\Http\Requests\Transactions;

use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $transaction = $this->route('transaction');

        return $user instanceof User
            && $transaction instanceof Transaction
            && $user->can('view', $transaction);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'transaction_date' => ['sometimes', 'date_format:Y-m-d'],
            'description' => ['sometimes', 'string', 'max:500'],
            'amount' => ['sometimes', 'numeric', 'gt:0'],
            'financial_account_id' => ['sometimes', 'integer', 'min:1'],
            'destination_financial_account_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'external_reference' => ['nullable', 'string', 'max:128'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Transactions;

use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class ReverseTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $transaction = $this->route('transaction');

        return $user instanceof User
            && $transaction instanceof Transaction
            && $user->can('reverse', $transaction);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}

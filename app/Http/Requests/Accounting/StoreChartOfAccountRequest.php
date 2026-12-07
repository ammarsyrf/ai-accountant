<?php

declare(strict_types=1);

namespace App\Http\Requests\Accounting;

use App\Domains\Accounting\Enums\AccountType;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreChartOfAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->can('create', ChartOfAccount::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'code' => [
                'required',
                'string',
                'max:32',
                'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('chart_of_accounts', 'code')->where('user_id', $user->id),
            ],
            'name' => ['required', 'string', 'max:160'],
            'account_type' => ['required', 'string', Rule::enum(AccountType::class)],
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('chart_of_accounts', 'id')->where('user_id', $user->id),
            ],
        ];
    }
}

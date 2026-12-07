<?php

declare(strict_types=1);

namespace App\Http\Requests\Wealth;

use App\Domains\Wealth\Enums\LiabilityType;
use App\Domains\Wealth\Models\Liability;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreLiabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->can('create', Liability::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'liability_type' => ['required', 'string', Rule::enum(LiabilityType::class)],
            'original_amount' => ['required', 'numeric', 'gt:0'],
            'outstanding_amount' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'chart_of_account_id' => ['nullable', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

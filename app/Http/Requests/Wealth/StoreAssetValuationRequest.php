<?php

declare(strict_types=1);

namespace App\Http\Requests\Wealth;

use App\Domains\Wealth\Enums\ValuationMethod;
use App\Domains\Wealth\Models\Asset;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreAssetValuationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $asset = $this->route('asset');

        return $user instanceof User && $asset instanceof Asset && $user->can('update', $asset);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'valuation_date' => ['required', 'date_format:Y-m-d'],
            'value' => ['required', 'numeric', 'min:0'],
            'valuation_method' => ['sometimes', 'string', Rule::enum(ValuationMethod::class)],
            'source' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}

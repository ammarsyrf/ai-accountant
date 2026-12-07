<?php

declare(strict_types=1);

namespace App\Http\Requests\Wealth;

use App\Domains\Wealth\Enums\AssetType;
use App\Domains\Wealth\Models\Asset;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->can('create', Asset::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'asset_type' => ['required', 'string', Rule::enum(AssetType::class)],
            'acquisition_date' => ['required', 'date_format:Y-m-d'],
            'acquisition_cost' => ['required', 'numeric', 'min:0'],
            'chart_of_account_id' => ['nullable', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Wealth;

use App\Domains\Wealth\Models\Asset;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateAssetRequest extends FormRequest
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
            'name' => ['sometimes', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}

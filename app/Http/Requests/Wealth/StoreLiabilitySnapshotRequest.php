<?php

declare(strict_types=1);

namespace App\Http\Requests\Wealth;

use App\Domains\Wealth\Models\Liability;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class StoreLiabilitySnapshotRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $liability = $this->route('liability');

        return $user instanceof User && $liability instanceof Liability && $user->can('update', $liability);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'snapshot_date' => ['required', 'date_format:Y-m-d'],
            'outstanding_amount' => ['required', 'numeric', 'min:0'],
            'source' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}

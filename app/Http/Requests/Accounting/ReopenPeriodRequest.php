<?php

declare(strict_types=1);

namespace App\Http\Requests\Accounting;

use App\Domains\Accounting\Models\AccountingPeriod;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class ReopenPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $period = $this->route('accountingPeriod');

        return $user instanceof User
            && $period instanceof AccountingPeriod
            && $user->can('update', $period);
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

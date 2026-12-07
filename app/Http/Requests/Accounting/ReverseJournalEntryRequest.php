<?php

declare(strict_types=1);

namespace App\Http\Requests\Accounting;

use App\Domains\Accounting\Models\JournalEntry;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class ReverseJournalEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $entry = $this->route('journalEntry');

        return $user instanceof User
            && $entry instanceof JournalEntry
            && $user->can('reverse', $entry);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
            'reversal_date' => ['nullable', 'date_format:Y-m-d'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ];
    }
}

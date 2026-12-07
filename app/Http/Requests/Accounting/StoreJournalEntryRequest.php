<?php

declare(strict_types=1);

namespace App\Http\Requests\Accounting;

use App\Domains\Accounting\DTOs\JournalLineData;
use App\Domains\Accounting\DTOs\PostJournalData;
use App\Domains\Accounting\Models\JournalEntry;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class StoreJournalEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->can('create', JournalEntry::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:500'],
            'currency_code' => ['sometimes', 'string', 'size:3'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.chart_of_account_id' => ['required', 'integer', 'min:1'],
            'lines.*.debit' => ['required', 'numeric', 'min:0'],
            'lines.*.credit' => ['required', 'numeric', 'min:0'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function toPostJournalData(): PostJournalData
    {
        $validated = $this->validated();
        $lines = [];

        foreach ($validated['lines'] as $line) {
            $lines[] = new JournalLineData(
                chartOfAccountId: (int) $line['chart_of_account_id'],
                debit: MoneyDecimal::of((string) $line['debit']),
                credit: MoneyDecimal::of((string) $line['credit']),
                description: isset($line['description']) ? trim((string) $line['description']) : null,
            );
        }

        $headerKey = $this->header('Idempotency-Key');
        $rawKey = $validated['idempotency_key'] ?? (is_string($headerKey) ? $headerKey : null);
        $idempotencyKey = is_string($rawKey) && trim($rawKey) !== ''
            ? trim($rawKey)
            : (string) Str::uuid();

        return new PostJournalData(
            entryDate: CarbonImmutable::createFromFormat('Y-m-d', $validated['entry_date'], 'UTC')->startOfDay(),
            description: (string) $validated['description'],
            idempotencyKey: $idempotencyKey,
            lines: $lines,
            currencyCode: strtoupper((string) ($validated['currency_code'] ?? config('accountant.base_currency', 'IDR'))),
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources\Imports;

use App\Domains\Imports\Models\ImportBatch;
use App\Domains\Imports\Models\ImportRow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ImportBatch */
final class ImportBatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'source_account_id' => $this->source_account_id,
            'filename' => $this->filename,
            'checksum' => $this->checksum,
            'status' => $this->status->value,
            'headers' => $this->headers_json ?? [],
            'mapping' => $this->mapping_json ?? [],
            'totals' => $this->totals ?? [
                'total_rows' => 0,
                'valid_rows' => 0,
                'invalid_rows' => 0,
                'duplicate_rows' => 0,
                'committed_rows' => 0,
            ],
            'opening_balance_amount' => $this->opening_balance_amount !== null ? (string) $this->opening_balance_amount : null,
            'opening_balance_date' => $this->opening_balance_date?->toDateString(),
            'committed_at' => $this->committed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'rows' => $this->whenLoaded('rows', fn () => $this->rows->map(fn (ImportRow $row): array => [
                'id' => $row->id,
                'row_number' => $row->row_number,
                'raw_data' => $row->raw_data,
                'normalized_data' => $row->normalized_data,
                'validation_errors' => $row->validation_errors ?? [],
                'duplicate_key' => $row->duplicate_key,
                'status' => $row->status->value,
                'transaction_id' => $row->transaction_id,
            ])->values()->all()),
        ];
    }
}

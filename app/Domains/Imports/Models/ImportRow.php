<?php

declare(strict_types=1);

namespace App\Domains\Imports\Models;

use App\Domains\Imports\Enums\ImportRowStatus;
use App\Domains\Transactions\Models\Transaction;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'import_batch_id',
    'row_number',
    'raw_data',
    'normalized_data',
    'validation_errors',
    'duplicate_key',
    'status',
    'transaction_id',
])]
class ImportRow extends Model
{
    protected $table = 'import_rows';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'raw_data' => 'array',
            'normalized_data' => 'array',
            'validation_errors' => 'array',
            'status' => ImportRowStatus::class,
        ];
    }

    /**
     * @return BelongsTo<ImportBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }
}

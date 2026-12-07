<?php

declare(strict_types=1);

namespace App\Domains\Imports\Models;

use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use App\Domains\Imports\Enums\ImportBatchStatus;
use App\Domains\Transactions\Models\FinancialAccount;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'source_account_id',
    'filename',
    'storage_disk',
    'storage_path',
    'checksum',
    'status',
    'headers_json',
    'mapping_json',
    'totals',
    'opening_balance_amount',
    'opening_balance_date',
    'committed_at',
])]
class ImportBatch extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'import_batches';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ImportBatchStatus::class,
            'headers_json' => 'array',
            'mapping_json' => 'array',
            'totals' => 'array',
            'opening_balance_amount' => 'decimal:2',
            'opening_balance_date' => 'date:Y-m-d',
            'committed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<FinancialAccount, $this>
     */
    public function sourceAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'source_account_id');
    }

    /**
     * @return HasMany<ImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class, 'import_batch_id')->orderBy('row_number');
    }
}

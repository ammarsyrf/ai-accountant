<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Models;

use App\Domains\AI\Models\ExtractionItem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'transaction_id',
    'source_type',
    'source_id',
    'source_reference',
    'evidence_type',
    'linked_at',
])]
class TransactionSource extends Model
{
    protected $table = 'transaction_sources';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'linked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }

    public function extractionItem(): BelongsTo
    {
        return $this->belongsTo(ExtractionItem::class, 'source_id');
    }
}

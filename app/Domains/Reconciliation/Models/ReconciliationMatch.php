<?php

declare(strict_types=1);

namespace App\Domains\Reconciliation\Models;

use App\Domains\AI\Models\ExtractionItem;
use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use App\Domains\Reconciliation\Enums\ReconciliationMatchStatus;
use App\Domains\Reconciliation\Enums\ReconciliationMatchType;
use App\Domains\Transactions\Models\Transaction;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'extraction_item_id',
    'source_transaction_id',
    'matched_transaction_id',
    'match_type',
    'status',
    'confidence',
    'reason',
    'candidate_transaction_ids',
    'resolved_at',
])]
class ReconciliationMatch extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'reconciliation_matches';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'match_type' => ReconciliationMatchType::class,
            'status' => ReconciliationMatchStatus::class,
            'candidate_transaction_ids' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ExtractionItem, $this>
     */
    public function extractionItem(): BelongsTo
    {
        return $this->belongsTo(ExtractionItem::class, 'extraction_item_id');
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function sourceTransaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'source_transaction_id');
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function matchedTransaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'matched_transaction_id');
    }
}

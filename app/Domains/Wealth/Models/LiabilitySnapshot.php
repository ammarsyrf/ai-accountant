<?php

declare(strict_types=1);

namespace App\Domains\Wealth\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'liability_id',
    'snapshot_date',
    'outstanding_amount',
    'currency_code',
    'source',
    'notes',
])]
class LiabilitySnapshot extends Model
{
    protected $table = 'liability_snapshots';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'snapshot_date' => 'date:Y-m-d',
            'outstanding_amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Liability, $this>
     */
    public function liability(): BelongsTo
    {
        return $this->belongsTo(Liability::class, 'liability_id');
    }
}

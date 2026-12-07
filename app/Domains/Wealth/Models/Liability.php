<?php

declare(strict_types=1);

namespace App\Domains\Wealth\Models;

use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use App\Domains\Wealth\Enums\LiabilityStatus;
use App\Domains\Wealth\Enums\LiabilityType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'chart_of_account_id',
    'name',
    'liability_type',
    'original_amount',
    'currency_code',
    'start_date',
    'due_date',
    'status',
    'description',
])]
class Liability extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'liabilities';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'liability_type' => LiabilityType::class,
            'original_amount' => 'decimal:2',
            'start_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'status' => LiabilityStatus::class,
        ];
    }

    /**
     * @return BelongsTo<ChartOfAccount, $this>
     */
    public function chartOfAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'chart_of_account_id');
    }

    /**
     * @return HasMany<LiabilitySnapshot, $this>
     */
    public function snapshots(): HasMany
    {
        return $this->hasMany(LiabilitySnapshot::class, 'liability_id')
            ->orderByDesc('snapshot_date')
            ->orderByDesc('id');
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\Wealth\Models;

use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use App\Domains\Wealth\Enums\AssetType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'chart_of_account_id',
    'name',
    'asset_type',
    'acquisition_date',
    'acquisition_cost',
    'currency_code',
    'description',
    'is_active',
])]
class Asset extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'assets';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'asset_type' => AssetType::class,
            'acquisition_date' => 'date:Y-m-d',
            'acquisition_cost' => 'decimal:2',
            'is_active' => 'boolean',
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
     * @return HasMany<AssetValuation, $this>
     */
    public function valuations(): HasMany
    {
        return $this->hasMany(AssetValuation::class, 'asset_id')
            ->orderByDesc('valuation_date')
            ->orderByDesc('id');
    }
}

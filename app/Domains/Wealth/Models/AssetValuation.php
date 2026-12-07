<?php

declare(strict_types=1);

namespace App\Domains\Wealth\Models;

use App\Domains\Wealth\Enums\ValuationMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'asset_id',
    'valuation_date',
    'value',
    'currency_code',
    'valuation_method',
    'source',
    'notes',
])]
class AssetValuation extends Model
{
    protected $table = 'asset_valuations';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'valuation_date' => 'date:Y-m-d',
            'value' => 'decimal:2',
            'valuation_method' => ValuationMethod::class,
        ];
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }
}

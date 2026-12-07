<?php

declare(strict_types=1);

namespace App\Domains\Planning\Models;

use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use App\Domains\Transactions\Models\Category;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'category_id',
    'name',
    'period_type',
    'start_date',
    'end_date',
    'amount_limit',
    'currency_code',
    'alert_threshold_percent',
    'is_active',
])]
class Budget extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'budgets';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'amount_limit' => 'decimal:2',
            'alert_threshold_percent' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Models;

use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use App\Domains\Transactions\Enums\CategoryType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'parent_id',
    'chart_of_account_id',
    'name',
    'category_type',
    'is_system',
    'is_active',
])]
class Category extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'categories';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category_type' => CategoryType::class,
            'is_system' => 'boolean',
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
}

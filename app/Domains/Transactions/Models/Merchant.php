<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Models;

use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'name',
    'normalized_name',
    'default_category_id',
])]
class Merchant extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'merchants';

    /**
     * @return BelongsTo<Category, $this>
     */
    public function defaultCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'default_category_id');
    }
}

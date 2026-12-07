<?php

declare(strict_types=1);

namespace App\Domains\Planning\Models;

use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use App\Domains\Transactions\Models\FinancialAccount;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'linked_financial_account_id',
    'name',
    'target_amount',
    'current_amount',
    'currency_code',
    'target_date',
    'status',
    'notes',
])]
class FinancialGoal extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'financial_goals';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_amount' => 'decimal:2',
            'current_amount' => 'decimal:2',
            'target_date' => 'date:Y-m-d',
        ];
    }

    /**
     * @return BelongsTo<FinancialAccount, $this>
     */
    public function linkedAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'linked_financial_account_id');
    }
}

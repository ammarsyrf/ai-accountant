<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Models;

use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use App\Domains\Transactions\Enums\FinancialAccountType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'chart_of_account_id',
    'name',
    'institution',
    'account_type',
    'account_number_masked',
    'currency_code',
    'opening_balance',
    'opening_balance_date',
    'is_active',
])]
class FinancialAccount extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'financial_accounts';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'account_type' => FinancialAccountType::class,
            'opening_balance' => 'decimal:2',
            'opening_balance_date' => 'date:Y-m-d',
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
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'financial_account_id');
    }
}

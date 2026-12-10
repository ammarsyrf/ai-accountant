<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Models;

use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'financial_account_id',
    'destination_financial_account_id',
    'linked_transaction_id',
    'category_id',
    'merchant_id',
    'transaction_type',
    'transaction_date',
    'description',
    'amount',
    'currency_code',
    'exchange_rate',
    'base_amount',
    'status',
    'external_reference',
    'notes',
])]
class Transaction extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'transactions';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transaction_type' => TransactionType::class,
            'transaction_date' => 'date:Y-m-d',
            'amount' => 'decimal:2',
            'exchange_rate' => 'decimal:8',
            'base_amount' => 'decimal:2',
            'status' => TransactionStatus::class,
        ];
    }

    /**
     * @return BelongsTo<FinancialAccount, $this>
     */
    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    /**
     * @return BelongsTo<FinancialAccount, $this>
     */
    public function destinationFinancialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'destination_financial_account_id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /**
     * @return BelongsTo<Merchant, $this>
     */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class, 'merchant_id');
    }

    /**
     * @return HasMany<TransactionSource, $this>
     */
    public function sources(): HasMany
    {
        return $this->hasMany(TransactionSource::class, 'transaction_id');
    }

    /**
     * @return HasMany<JournalEntry, $this>
     */
    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class, 'transaction_id')->orderBy('id');
    }

    /**
     * Statuses that count toward dashboard totals and reports. Email-sourced
     * transactions land as Confirmed and therefore count immediately without a
     * ledger posting; Posted stays included so ledger-posted rows keep counting.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeCounted(Builder $query): Builder
    {
        return $query->whereIn('status', [
            TransactionStatus::Confirmed->value,
            TransactionStatus::Posted->value,
        ]);
    }
}

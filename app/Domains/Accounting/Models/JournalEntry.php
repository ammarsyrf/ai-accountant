<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Models;

use App\Domains\Accounting\Enums\JournalStatus;
use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

#[Fillable([
    'user_id',
    'accounting_period_id',
    'transaction_id',
    'entry_number',
    'entry_date',
    'currency_code',
    'description',
    'status',
    'idempotency_key',
    'reversal_of_id',
    'reversal_reason',
    'posted_at',
    'reversed_at',
])]
class JournalEntry extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'journal_entries';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entry_date' => 'date:Y-m-d',
            'status' => JournalStatus::class,
            'posted_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(static function (self $entry): void {
            if (self::originalStatus($entry) !== JournalStatus::Draft) {
                throw new LogicException('Posted or reversed journal entries cannot be deleted.');
            }
        });

        static::updating(static function (self $entry): void {
            $original = self::originalStatus($entry);

            if ($original === JournalStatus::Reversed) {
                throw new LogicException('Reversed journal entries are immutable.');
            }

            if ($original !== JournalStatus::Posted) {
                return;
            }

            $dirty = array_keys($entry->getDirty());
            $allowed = ['status', 'reversed_at', 'updated_at'];
            $onlyReversalTransition = array_diff($dirty, $allowed) === []
                && $entry->status === JournalStatus::Reversed;

            if (! $onlyReversalTransition) {
                throw new LogicException('Posted journal entries are immutable.');
            }
        });
    }

    private static function originalStatus(self $entry): ?JournalStatus
    {
        $raw = $entry->getRawOriginal('status');

        return is_string($raw) ? JournalStatus::tryFrom($raw) : null;
    }

    public function markAsReversed(CarbonInterface $at): void
    {
        $this->status = JournalStatus::Reversed;
        $this->reversed_at = $at;
        $this->save();
    }

    /**
     * @return BelongsTo<AccountingPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(AccountingPeriod::class, 'accounting_period_id');
    }

    /**
     * @return HasMany<JournalLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('line_number');
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    /**
     * @return HasOne<JournalEntry, $this>
     */
    public function reversedBy(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }
}

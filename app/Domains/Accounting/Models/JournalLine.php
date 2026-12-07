<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Models;

use App\Domains\Accounting\Enums\JournalStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'journal_entry_id',
    'chart_of_account_id',
    'line_number',
    'debit',
    'credit',
    'description',
])]
class JournalLine extends Model
{
    protected $table = 'journal_lines';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'debit' => 'decimal:2',
            'credit' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        $guard = static function (self $line): void {
            $status = JournalEntry::query()->whereKey($line->journal_entry_id)->value('status');
            $resolved = $status instanceof JournalStatus ? $status : JournalStatus::tryFrom((string) $status);

            if ($resolved !== JournalStatus::Draft) {
                throw new LogicException('Cannot modify lines of a posted or reversed journal entry.');
            }
        };

        static::creating($guard);
        static::updating($guard);
        static::deleting($guard);
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * @return BelongsTo<ChartOfAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'chart_of_account_id');
    }
}

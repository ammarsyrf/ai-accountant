<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Models;

use App\Domains\Integrations\Enums\SyncRunStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'connected_account_id',
    'started_at',
    'finished_at',
    'status',
    'items_scanned',
    'items_processed',
    'error_code',
    'error_message',
    'correlation_id',
])]
class SyncRun extends Model
{
    protected $table = 'sync_runs';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SyncRunStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'items_scanned' => 'integer',
            'items_processed' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ConnectedAccount, $this>
     */
    public function connectedAccount(): BelongsTo
    {
        return $this->belongsTo(ConnectedAccount::class, 'connected_account_id');
    }
}

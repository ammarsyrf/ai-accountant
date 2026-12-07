<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Models;

use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use App\Domains\Ingestion\Enums\IngestionEventStatus;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Models\SyncRun;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'connected_account_id',
    'source_message_id',
    'sync_run_id',
    'idempotency_key',
    'event_type',
    'status',
    'metadata',
    'processed_at',
])]
class IngestionEvent extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'ingestion_events';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => IngestionEventStatus::class,
            'metadata' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ConnectedAccount, $this>
     */
    public function connectedAccount(): BelongsTo
    {
        return $this->belongsTo(ConnectedAccount::class, 'connected_account_id');
    }

    /**
     * @return BelongsTo<SourceMessage, $this>
     */
    public function sourceMessage(): BelongsTo
    {
        return $this->belongsTo(SourceMessage::class, 'source_message_id');
    }

    /**
     * @return BelongsTo<SyncRun, $this>
     */
    public function syncRun(): BelongsTo
    {
        return $this->belongsTo(SyncRun::class, 'sync_run_id');
    }
}

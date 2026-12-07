<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'connected_account_id',
    'cursor_key',
    'cursor_value',
])]
class SyncCursor extends Model
{
    protected $table = 'sync_cursors';

    /**
     * @return BelongsTo<ConnectedAccount, $this>
     */
    public function connectedAccount(): BelongsTo
    {
        return $this->belongsTo(ConnectedAccount::class, 'connected_account_id');
    }
}

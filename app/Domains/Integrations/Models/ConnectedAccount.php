<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Models;

use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'provider',
    'display_name',
    'email_address',
    'provider_account_id',
    'access_token_encrypted',
    'refresh_token_encrypted',
    'token_expires_at',
    'scopes',
    'status',
    'last_synced_at',
])]
#[Hidden(['access_token_encrypted', 'refresh_token_encrypted'])]
class ConnectedAccount extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'connected_accounts';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => IntegrationProvider::class,
            'status' => ConnectionStatus::class,
            'scopes' => 'array',
            'token_expires_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<SyncRun, $this>
     */
    public function syncRuns(): HasMany
    {
        return $this->hasMany(SyncRun::class, 'connected_account_id')->orderByDesc('id');
    }

    /**
     * @return HasMany<SyncCursor, $this>
     */
    public function syncCursors(): HasMany
    {
        return $this->hasMany(SyncCursor::class, 'connected_account_id');
    }
}

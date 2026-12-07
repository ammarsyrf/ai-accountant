<?php

declare(strict_types=1);

namespace App\Http\Resources\Integrations;

use App\Domains\Integrations\Models\ConnectedAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ConnectedAccount */
final class ConnectedAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider->value,
            'display_name' => $this->display_name,
            'email_address' => $this->email_address,
            'provider_account_id' => $this->provider_account_id,
            'scopes' => $this->scopes ?? [],
            'status' => $this->status->value,
            'token_expires_at' => $this->token_expires_at?->toIso8601String(),
            'last_synced_at' => $this->last_synced_at?->toIso8601String(),
        ];
    }
}

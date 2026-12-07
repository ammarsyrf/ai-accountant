<?php

declare(strict_types=1);

namespace App\Http\Resources\Wealth;

use App\Domains\Wealth\Models\Liability;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Liability */
final class LiabilityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $latestSnapshot = $this->whenLoaded('snapshots', fn () => $this->snapshots->first());
        $outstanding = $latestSnapshot !== null ? (string) $latestSnapshot->outstanding_amount : (string) $this->original_amount;

        return [
            'id' => $this->id,
            'chart_of_account_id' => $this->chart_of_account_id,
            'name' => $this->name,
            'liability_type' => $this->liability_type->value,
            'original_amount' => (string) $this->original_amount,
            'outstanding_amount' => $outstanding,
            'currency_code' => $this->currency_code,
            'start_date' => $this->start_date->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'status' => $this->status->value,
            'description' => $this->description,
            'snapshots' => $this->whenLoaded(
                'snapshots',
                fn () => LiabilitySnapshotResource::collection($this->snapshots)->resolve($request),
                [],
            ),
        ];
    }
}

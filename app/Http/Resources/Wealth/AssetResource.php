<?php

declare(strict_types=1);

namespace App\Http\Resources\Wealth;

use App\Domains\Wealth\Models\Asset;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Asset */
final class AssetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $latestValuation = $this->whenLoaded('valuations', fn () => $this->valuations->first());
        $currentValue = $latestValuation !== null ? (string) $latestValuation->value : (string) $this->acquisition_cost;

        return [
            'id' => $this->id,
            'chart_of_account_id' => $this->chart_of_account_id,
            'name' => $this->name,
            'asset_type' => $this->asset_type->value,
            'acquisition_date' => $this->acquisition_date->toDateString(),
            'acquisition_cost' => (string) $this->acquisition_cost,
            'current_value' => $currentValue,
            'currency_code' => $this->currency_code,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'valuations' => $this->whenLoaded(
                'valuations',
                fn () => AssetValuationResource::collection($this->valuations)->resolve($request),
                [],
            ),
        ];
    }
}

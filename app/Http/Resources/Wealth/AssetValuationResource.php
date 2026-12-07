<?php

declare(strict_types=1);

namespace App\Http\Resources\Wealth;

use App\Domains\Wealth\Models\AssetValuation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AssetValuation */
final class AssetValuationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'valuation_date' => $this->valuation_date->toDateString(),
            'value' => (string) $this->value,
            'currency_code' => $this->currency_code,
            'valuation_method' => $this->valuation_method->value,
            'source' => $this->source,
            'notes' => $this->notes,
        ];
    }
}

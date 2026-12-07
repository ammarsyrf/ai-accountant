<?php

declare(strict_types=1);

namespace App\Http\Resources\Wealth;

use App\Domains\Wealth\Models\LiabilitySnapshot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LiabilitySnapshot */
final class LiabilitySnapshotResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'snapshot_date' => $this->snapshot_date->toDateString(),
            'outstanding_amount' => (string) $this->outstanding_amount,
            'currency_code' => $this->currency_code,
            'source' => $this->source,
            'notes' => $this->notes,
        ];
    }
}

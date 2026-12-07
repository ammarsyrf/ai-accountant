<?php

declare(strict_types=1);

namespace App\Http\Resources\Transactions;

use App\Domains\Transactions\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Category */
final class CategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'category_type' => $this->category_type->value,
            'chart_of_account_id' => $this->chart_of_account_id,
            'is_system' => $this->is_system,
            'is_active' => $this->is_active,
        ];
    }
}

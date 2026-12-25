<?php

declare(strict_types=1);

namespace App\Domains\AI\Models;

use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use App\Support\Security\Casts\SafeEncryptedArray;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'extraction_result_id',
    'user_id',
    'transaction_type',
    'merchant',
    'transaction_date',
    'amount',
    'currency',
    'description',
    'payment_status',
    'payment_method',
    'reference',
    'tax_amount',
    'fee_amount',
    'suggested_category',
    'confidence',
    'validation_status',
    'raw_item_json',
])]
class ExtractionItem extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'extraction_items';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transaction_date' => 'date',
            'raw_item_json' => SafeEncryptedArray::class,
        ];
    }

    /**
     * @return BelongsTo<ExtractionResult, $this>
     */
    public function extractionResult(): BelongsTo
    {
        return $this->belongsTo(ExtractionResult::class, 'extraction_result_id');
    }
}

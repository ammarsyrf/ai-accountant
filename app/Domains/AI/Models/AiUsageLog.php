<?php

declare(strict_types=1);

namespace App\Domains\AI\Models;

use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'user_id',
    'provider',
    'model',
    'feature',
    'prompt_tokens',
    'completion_tokens',
    'total_tokens',
    'status',
    'error_code',
    'created_at',
])]
class AiUsageLog extends Model implements OwnedResource
{
    use BelongsToOwner;

    public $timestamps = false;

    protected $table = 'ai_usage_logs';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'total_tokens' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}

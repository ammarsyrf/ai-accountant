<?php

declare(strict_types=1);

namespace App\Domains\Assistant\Models;

use App\Domains\Identity\Contracts\OwnedResource;
use App\Domains\Identity\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'title',
    'last_message_at',
])]
class AiConversation extends Model implements OwnedResource
{
    use BelongsToOwner;

    protected $table = 'ai_conversations';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<AiMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class, 'ai_conversation_id')->orderBy('id');
    }
}

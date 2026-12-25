<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

final class SenderRegistry extends Model
{
    public const TRUST_DISCOVERED = 'discovered';

    public const TRUST_VERIFIED = 'verified';

    public const TRUST_TRUSTED = 'trusted';

    public const TRUST_SUSPICIOUS = 'suspicious';

    public const TRUST_REJECTED = 'rejected';

    protected $table = 'sender_registry';

    protected $fillable = [
        'slug',
        'name',
        'kind',
        'from_patterns',
        'subject_patterns',
        'parser_class',
        'parser_version',
        'is_active',
        'trust_status',
        'trust_verified_at',
        'trust_verified_by',
        'trust_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_patterns' => 'array',
            'subject_patterns' => 'array',
            'parser_version' => 'integer',
            'is_active' => 'boolean',
            'trust_verified_at' => 'datetime',
        ];
    }

    public function isTrusted(): bool
    {
        return $this->is_active && $this->trust_status === self::TRUST_TRUSTED;
    }

    public function isBlocked(): bool
    {
        return in_array($this->trust_status, [self::TRUST_SUSPICIOUS, self::TRUST_REJECTED], true);
    }

    public function markTrusted(User $owner, ?string $notes = null): self
    {
        if ($this->trust_status === self::TRUST_REJECTED) {
            throw new \DomainException('Rejected sender cannot be silently reactivated to trusted.');
        }

        $this->forceFill([
            'is_active' => true,
            'trust_status' => self::TRUST_TRUSTED,
            'trust_verified_at' => now(),
            'trust_verified_by' => $owner->id,
            'trust_notes' => $notes,
        ])->save();

        return $this;
    }

    public function markSuspicious(?string $notes = null): self
    {
        $this->forceFill([
            'is_active' => false,
            'trust_status' => self::TRUST_SUSPICIOUS,
            'trust_notes' => $notes,
        ])->save();

        return $this;
    }

    public function markRejected(User $owner, ?string $notes = null): self
    {
        $this->forceFill([
            'is_active' => false,
            'trust_status' => self::TRUST_REJECTED,
            'trust_verified_at' => now(),
            'trust_verified_by' => $owner->id,
            'trust_notes' => $notes,
        ])->save();

        return $this;
    }

    /**
     * @return list<string>
     */
    public static function activeFromPatterns(): array
    {
        $rows = self::query()
            ->where('is_active', true)
            ->where('trust_status', '!=', self::TRUST_SUSPICIOUS)
            ->where('trust_status', '!=', self::TRUST_REJECTED)
            ->pluck('from_patterns');

        $patterns = [];
        foreach ($rows as $list) {
            if (! is_array($list)) {
                continue;
            }
            foreach ($list as $pattern) {
                $normalized = strtolower(trim((string) $pattern));
                if ($normalized !== '') {
                    $patterns[] = $normalized;
                }
            }
        }

        return array_values(array_unique($patterns));
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Models;

use Illuminate\Database\Eloquent\Model;

final class SenderRegistry extends Model
{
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
        ];
    }

    /**
     * @return list<string>
     */
    public static function activeFromPatterns(): array
    {
        $rows = self::query()
            ->where('is_active', true)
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

<?php

declare(strict_types=1);

namespace App\Domains\Identity\Services;

use App\Domains\Identity\Models\AuditLog;
use App\Models\User;
use App\Support\Security\SensitiveDataRedactor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class AuditLogger
{
    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function record(
        string $action,
        ?User $actor = null,
        ?Model $auditable = null,
        array $oldValues = [],
        array $newValues = [],
        ?Request $request = null,
    ): AuditLog {
        $resolvedRequest = $request ?? (app()->bound('request') ? app('request') : null);
        $correlationId = $resolvedRequest instanceof Request
            ? $resolvedRequest->attributes->get('correlation_id')
            : null;
        $userAgent = $resolvedRequest instanceof Request ? $resolvedRequest->userAgent() : null;

        return AuditLog::query()->create([
            'user_id' => $actor?->getKey(),
            'action' => $action,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'old_values' => $oldValues === [] ? null : SensitiveDataRedactor::redact($oldValues),
            'new_values' => $newValues === [] ? null : SensitiveDataRedactor::redact($newValues),
            'ip_address' => $resolvedRequest instanceof Request ? $resolvedRequest->ip() : null,
            'user_agent' => is_string($userAgent) ? Str::limit($userAgent, 512, '') : null,
            'correlation_id' => is_string($correlationId) ? $correlationId : null,
            'created_at' => now(),
        ]);
    }
}

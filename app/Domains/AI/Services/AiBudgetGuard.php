<?php

declare(strict_types=1);

namespace App\Domains\AI\Services;

use App\Domains\AI\Exceptions\AiProviderException;
use App\Domains\AI\Models\AiUsageLog;
use App\Models\User;
use Carbon\CarbonImmutable;

final class AiBudgetGuard
{
    /**
     * @return array{requests: int, tokens: int, daily_request_limit: int, daily_token_limit: int}
     */
    public function todayUsage(User $owner): array
    {
        $startOfDay = CarbonImmutable::now('UTC')->startOfDay();

        $query = AiUsageLog::query()
            ->forOwner($owner)
            ->where('created_at', '>=', $startOfDay)
            ->where(static function ($q): void {
                $q->whereNull('error_code')
                    ->orWhere('error_code', '!=', 'QUOTA_EXCEEDED');
            });

        return [
            'requests' => (clone $query)->count(),
            'tokens' => (int) (clone $query)->sum('total_tokens'),
            'daily_request_limit' => (int) config('ai.budget.daily_request_limit', 500),
            'daily_token_limit' => (int) config('ai.budget.daily_token_limit', 250000),
        ];
    }

    public function ensureWithinBudget(User $owner): void
    {
        $usage = $this->todayUsage($owner);

        if ($usage['requests'] >= $usage['daily_request_limit']) {
            throw new AiProviderException('Daily AI request budget exceeded.', 'QUOTA_EXCEEDED');
        }

        if ($usage['tokens'] >= $usage['daily_token_limit']) {
            throw new AiProviderException('Daily AI token budget exceeded.', 'QUOTA_EXCEEDED');
        }
    }

    public function recordUsage(
        User $owner,
        string $provider,
        string $model,
        string $feature,
        int $promptTokens,
        int $completionTokens,
        int $totalTokens,
        string $status,
        ?string $errorCode = null,
    ): AiUsageLog {
        return AiUsageLog::query()->create([
            'user_id' => $owner->id,
            'provider' => $provider,
            'model' => $model,
            'feature' => $feature,
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
            'status' => $status,
            'error_code' => $errorCode,
            'created_at' => CarbonImmutable::now('UTC'),
        ]);
    }
}

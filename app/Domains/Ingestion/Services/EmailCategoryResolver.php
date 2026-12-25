<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Services;

use App\Domains\Accounting\Enums\AccountType;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class EmailCategoryResolver
{
    /** Keyword => owner category name. First match wins, so specific beats generic. */
    private const RULES = [
        '/\b(spbu|pertamina|shell|goride|gocar|grabcar|grabbike|grab|gojek|kai|krl|mrt|transjakarta|parkir|tol)\b/i' => 'Transport',
        '/(food|resto|warkop|warung|kopi|coffee|bakso|mie|ayam|sate|cafe|kantin|kebab|katsu|kentang|sushi|ramen|nasi|burger|pizza|bento|dimsum|makanan|minuma|madura|alfamart|indomaret|alfamidi|superindo|hypermart|lawson|family ?mart|roti|bakery|martabak|seblak)/i' => 'Food & Groceries',
        '/(xxi|cgv|cinepolis|bioskop|minimania|wisata|dufan|ancol)/i' => 'Entertainment',
        '/(netflix|spotify|youtube|google|apple|steam|disney|vidio|icloud|chatgpt|openai|claude|anthropic|lynkid|qiospay|domainesia|tix ?id|pulsa|paket data|telkomsel|indosat|smartfren|digital)/i' => 'Subscriptions & Digital',
        '/\b(pln|listrik|pdam|indihome|biznet|bpjs|kost|sewa)\b/i' => 'Housing & Utilities',
        '/\b(biaya admin|admin fee|kredivo|spaylater|paylater|bunga|denda)\b/i' => 'Fees & Bank Charges',
        '/(top ?up|transfer ke|shopeepay|gopay|ovo|dana)/i' => 'Transfer & Top Up',
        '/\b(shopee|tokopedia|lazada|blibli|tiktok|tk |toko|cell)\b/i' => 'Shopping',
    ];

    public function resolve(
        User $owner,
        TransactionType $type,
        ?string $merchant,
        ?string $suggested = null,
        ?string $description = null,
    ): ?int {
        $haystack = trim(($merchant ?? '').' '.($description ?? ''));

        // Own-pocket moves stay type=transfer (never inflate expenses), always get a clear label.
        if ($type === TransactionType::Transfer) {
            $name = ($haystack !== '' && preg_match('/\b(poket|pocket|kantong)\b/i', $haystack) === 1)
                ? 'Pindah Poket'
                : 'Transfer Internal';

            return $this->find($owner, $name, 'expense');
        }

        if ($type === TransactionType::Income || $type === TransactionType::Refund) {
            if ($haystack !== '' && preg_match('/(kantong bersama|tabungan together)/i', $haystack) === 1) {
                return $this->find($owner, 'Kantong Bersama', 'income');
            }

            return $this->find($owner, 'Other Income', 'income');
        }

        // User-defined rules take highest priority over static keyword regexes (owner-scoped).
        if ($haystack !== '') {
            $userRuleCategoryId = $this->matchUserRule($owner, $merchant ?? '', $description ?? '');
            if ($userRuleCategoryId !== null) {
                return $userRuleCategoryId;
            }
        }

        $name = $suggested;
        if ($name === null || $name === '') {
            $name = 'General Expenses';
            foreach (self::RULES as $pattern => $category) {
                if ($haystack !== '' && preg_match($pattern, $haystack) === 1) {
                    $name = $category;
                    break;
                }
            }
        }

        return $this->find($owner, $name, 'expense');
    }

    private function matchUserRule(User $owner, string $merchant, string $description): ?int
    {
        $rules = DB::table('user_rules')
            ->where('user_id', $owner->id)
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('id')
            ->get(['match_type', 'pattern', 'category_id']);

        if ($rules->isEmpty()) {
            return null;
        }

        $merchantLower = mb_strtolower($merchant);
        $descLower = mb_strtolower($description);
        $combined = trim($merchantLower.' '.$descLower);

        foreach ($rules as $rule) {
            $pattern = mb_strtolower(trim((string) $rule->pattern));
            if ($pattern === '') {
                continue;
            }

            $target = match ((string) $rule->match_type) {
                'description' => $descLower,
                'merchant' => $merchantLower,
                default => $combined,
            };

            if ($target !== '' && str_contains($target, $pattern)) {
                $existsForOwner = Category::query()
                    ->forOwner($owner)
                    ->whereKey((int) $rule->category_id)
                    ->where('is_active', true)
                    ->exists();

                if ($existsForOwner) {
                    return (int) $rule->category_id;
                }
            }
        }

        return null;
    }

    private function find(User $owner, string $name, string $type): int
    {
        $cleanName = mb_substr(trim($name), 0, 128);
        $category = Category::query()->firstOrCreate(
            ['user_id' => $owner->id, 'name' => $cleanName, 'category_type' => $type],
            ['is_system' => false, 'is_active' => true],
        );

        // Transfers move between asset accounts, not income/expense COA.
        $isTransferLabel = in_array($cleanName, ['Pindah Poket', 'Transfer Internal'], true);
        if ($category->chart_of_account_id === null && ! $isTransferLabel) {
            $coaId = $this->resolveChartOfAccountId($owner, $cleanName, $type);
            if ($coaId !== null) {
                $category->forceFill(['chart_of_account_id' => $coaId])->save();
            }
        }

        return (int) $category->id;
    }

    private function resolveChartOfAccountId(User $owner, string $name, string $categoryType): ?int
    {
        if (! ChartOfAccount::query()->forOwner($owner)->exists()) {
            app(AccountingBootstrapper::class)->bootstrapOwner($owner);
        }

        $accountType = $categoryType === 'income' ? AccountType::Income : AccountType::Expense;

        $existing = ChartOfAccount::query()
            ->forOwner($owner)
            ->where('account_type', $accountType)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing instanceof ChartOfAccount) {
            return $existing->id;
        }

        $parentCode = $accountType === AccountType::Income ? '4000' : '5000';
        $rangeStart = $accountType === AccountType::Income ? 4400 : 5600;
        $rangeEnd = $accountType === AccountType::Income ? 4899 : 5899;
        $fallbackCode = $accountType === AccountType::Income ? '4900' : '5900';

        $parent = ChartOfAccount::query()->forOwner($owner)->where('code', $parentCode)->first();
        $usedCodes = ChartOfAccount::query()
            ->forOwner($owner)
            ->where('account_type', $accountType)
            ->pluck('code')
            ->all();

        $nextCode = null;
        for ($code = $rangeStart; $code <= $rangeEnd; $code++) {
            $candidate = (string) $code;
            if (! in_array($candidate, $usedCodes, true)) {
                $nextCode = $candidate;
                break;
            }
        }

        if ($nextCode === null) {
            $fallback = ChartOfAccount::query()->forOwner($owner)->where('code', $fallbackCode)->first();

            return $fallback?->id;
        }

        return ChartOfAccount::query()->create([
            'user_id' => $owner->id,
            'parent_id' => $parent?->id,
            'code' => $nextCode,
            'name' => $name,
            'account_type' => $accountType,
            'normal_balance' => $accountType->defaultNormalBalance(),
            'currency_code' => (string) config('accountant.base_currency', 'IDR'),
            'is_system' => false,
            'is_active' => true,
        ])->id;
    }
}

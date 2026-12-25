<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Services;

use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Category;
use App\Models\User;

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

    private function find(User $owner, string $name, string $type): int
    {
        return (int) Category::query()->firstOrCreate(
            ['user_id' => $owner->id, 'name' => $name, 'category_type' => $type],
            ['is_system' => false, 'is_active' => true],
        )->id;
    }
}

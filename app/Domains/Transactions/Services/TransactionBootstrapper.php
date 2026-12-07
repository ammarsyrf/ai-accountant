<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Services;

use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Transactions\Enums\CategoryType;
use App\Domains\Transactions\Models\Category;
use App\Models\User;

final class TransactionBootstrapper
{
    /**
     * @var list<array{name: string, type: CategoryType, coa_code: string}>
     */
    private const DEFAULT_CATEGORIES = [
        ['name' => 'Salary & Primary Income', 'type' => CategoryType::Income, 'coa_code' => '4100'],
        ['name' => 'Business & Freelance', 'type' => CategoryType::Income, 'coa_code' => '4200'],
        ['name' => 'Investment & Interest', 'type' => CategoryType::Income, 'coa_code' => '4300'],
        ['name' => 'Other Income', 'type' => CategoryType::Income, 'coa_code' => '4900'],

        ['name' => 'Food & Groceries', 'type' => CategoryType::Expense, 'coa_code' => '5100'],
        ['name' => 'Housing & Utilities', 'type' => CategoryType::Expense, 'coa_code' => '5200'],
        ['name' => 'Transport', 'type' => CategoryType::Expense, 'coa_code' => '5300'],
        ['name' => 'Subscriptions & Digital', 'type' => CategoryType::Expense, 'coa_code' => '5400'],
        ['name' => 'Fees & Bank Charges', 'type' => CategoryType::Expense, 'coa_code' => '5500'],
        ['name' => 'General Expenses', 'type' => CategoryType::Expense, 'coa_code' => '5900'],
    ];

    public function __construct(
        private readonly AccountingBootstrapper $accountingBootstrapper,
    ) {}

    public function bootstrapOwner(User $owner): void
    {
        if (! ChartOfAccount::query()->forOwner($owner)->exists()) {
            $this->accountingBootstrapper->bootstrapOwner($owner);
        }

        $coaByCode = ChartOfAccount::query()
            ->forOwner($owner)
            ->pluck('id', 'code');

        foreach (self::DEFAULT_CATEGORIES as $spec) {
            Category::query()->updateOrCreate(
                [
                    'user_id' => $owner->id,
                    'category_type' => $spec['type'],
                    'name' => $spec['name'],
                ],
                [
                    'chart_of_account_id' => $coaByCode->get($spec['coa_code']),
                    'is_system' => true,
                    'is_active' => true,
                ],
            );
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Services;

use App\Domains\Accounting\Enums\AccountType;
use App\Domains\Accounting\Enums\PeriodStatus;
use App\Domains\Accounting\Models\AccountingPeriod;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Models\User;

final class AccountingBootstrapper
{
    /**
     * @var list<array{code: string, name: string, type: AccountType, parent: ?string}>
     */
    private const DEFAULT_ACCOUNTS = [
        ['code' => '1000', 'name' => 'Assets', 'type' => AccountType::Asset, 'parent' => null],
        ['code' => '1110', 'name' => 'Cash on Hand', 'type' => AccountType::Asset, 'parent' => '1000'],
        ['code' => '1120', 'name' => 'Bank Accounts', 'type' => AccountType::Asset, 'parent' => '1000'],
        ['code' => '1130', 'name' => 'E-Wallet Accounts', 'type' => AccountType::Asset, 'parent' => '1000'],
        ['code' => '1200', 'name' => 'Savings & Deposits', 'type' => AccountType::Asset, 'parent' => '1000'],
        ['code' => '1300', 'name' => 'Investments', 'type' => AccountType::Asset, 'parent' => '1000'],
        ['code' => '1400', 'name' => 'Receivables', 'type' => AccountType::Asset, 'parent' => '1000'],
        ['code' => '1500', 'name' => 'Physical Assets', 'type' => AccountType::Asset, 'parent' => '1000'],

        ['code' => '2000', 'name' => 'Liabilities', 'type' => AccountType::Liability, 'parent' => null],
        ['code' => '2110', 'name' => 'Credit Card Payables', 'type' => AccountType::Liability, 'parent' => '2000'],
        ['code' => '2120', 'name' => 'Bills & Short-Term Payables', 'type' => AccountType::Liability, 'parent' => '2000'],
        ['code' => '2200', 'name' => 'Loans & Mortgages', 'type' => AccountType::Liability, 'parent' => '2000'],

        ['code' => '3000', 'name' => 'Equity', 'type' => AccountType::Equity, 'parent' => null],
        ['code' => '3100', 'name' => 'Owner Opening Equity', 'type' => AccountType::Equity, 'parent' => '3000'],
        ['code' => '3200', 'name' => 'Retained Surplus', 'type' => AccountType::Equity, 'parent' => '3000'],

        ['code' => '4000', 'name' => 'Income', 'type' => AccountType::Income, 'parent' => null],
        ['code' => '4100', 'name' => 'Salary & Primary Income', 'type' => AccountType::Income, 'parent' => '4000'],
        ['code' => '4200', 'name' => 'Business & Freelance Income', 'type' => AccountType::Income, 'parent' => '4000'],
        ['code' => '4300', 'name' => 'Investment & Interest Income', 'type' => AccountType::Income, 'parent' => '4000'],
        ['code' => '4900', 'name' => 'Other Income', 'type' => AccountType::Income, 'parent' => '4000'],

        ['code' => '5000', 'name' => 'Expenses', 'type' => AccountType::Expense, 'parent' => null],
        ['code' => '5100', 'name' => 'Food & Groceries', 'type' => AccountType::Expense, 'parent' => '5000'],
        ['code' => '5200', 'name' => 'Housing & Utilities', 'type' => AccountType::Expense, 'parent' => '5000'],
        ['code' => '5300', 'name' => 'Transport', 'type' => AccountType::Expense, 'parent' => '5000'],
        ['code' => '5400', 'name' => 'Subscriptions & Digital', 'type' => AccountType::Expense, 'parent' => '5000'],
        ['code' => '5500', 'name' => 'Fees & Bank Charges', 'type' => AccountType::Expense, 'parent' => '5000'],
        ['code' => '5900', 'name' => 'General Expenses', 'type' => AccountType::Expense, 'parent' => '5000'],
    ];

    public function bootstrapOwner(User $owner): void
    {
        $codeToId = [];

        foreach (self::DEFAULT_ACCOUNTS as $spec) {
            $account = ChartOfAccount::query()->updateOrCreate(
                [
                    'user_id' => $owner->id,
                    'code' => $spec['code'],
                ],
                [
                    'parent_id' => $spec['parent'] !== null ? ($codeToId[$spec['parent']] ?? null) : null,
                    'name' => $spec['name'],
                    'account_type' => $spec['type'],
                    'normal_balance' => $spec['type']->defaultNormalBalance(),
                    'currency_code' => (string) config('accountant.base_currency', 'IDR'),
                    'is_system' => true,
                    'is_active' => true,
                ],
            );

            $codeToId[$spec['code']] = $account->id;
        }

        $now = now()->utc();
        $start = $now->copy()->startOfMonth()->toDateString();
        $end = $now->copy()->endOfMonth()->toDateString();

        AccountingPeriod::query()->firstOrCreate(
            [
                'user_id' => $owner->id,
                'start_date' => $start,
                'end_date' => $end,
            ],
            [
                'name' => $now->format('Y-m'),
                'status' => PeriodStatus::Open,
            ],
        );
    }
}

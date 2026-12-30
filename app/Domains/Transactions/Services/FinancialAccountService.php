<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Services;

use App\Domains\Accounting\DTOs\JournalLineData;
use App\Domains\Accounting\DTOs\PostJournalData;
use App\Domains\Accounting\Enums\JournalStatus;
use App\Domains\Accounting\Exceptions\LedgerException;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Models\JournalLine;
use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Accounting\Services\LedgerPostingService;
use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use App\Support\Security\SensitiveDataRedactor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class FinancialAccountService
{
    public function __construct(
        private readonly AccountingBootstrapper $accountingBootstrapper,
        private readonly LedgerPostingService $postingService,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{
     *     name: string,
     *     account_type: FinancialAccountType,
     *     institution?: ?string,
     *     account_number?: ?string,
     *     chart_of_account_id?: ?int,
     *     opening_balance?: ?string,
     *     opening_balance_date?: ?string,
     * }  $data
     */
    public function create(User $owner, array $data): FinancialAccount
    {
        return DB::transaction(function () use ($owner, $data): FinancialAccount {
            if (! ChartOfAccount::query()->forOwner($owner)->exists()) {
                $this->accountingBootstrapper->bootstrapOwner($owner);
            }

            $accountType = $data['account_type'];
            $coaId = $data['chart_of_account_id'] ?? null;

            $coa = $coaId !== null
                ? ChartOfAccount::query()->forOwner($owner)->whereKey($coaId)->first()
                : ChartOfAccount::query()->forOwner($owner)->where('code', $accountType->defaultCoaCode())->first();

            if (! $coa instanceof ChartOfAccount || ! $coa->is_active) {
                throw new LedgerException('Selected chart of account is invalid or inactive for this owner.');
            }

            $openingBalance = isset($data['opening_balance']) && trim((string) $data['opening_balance']) !== ''
                ? MoneyDecimal::of((string) $data['opening_balance'])
                : MoneyDecimal::zero();

            if ($openingBalance->isNegative()) {
                throw new LedgerException('Opening balance cannot be negative.');
            }

            $masked = isset($data['account_number']) && trim((string) $data['account_number']) !== ''
                ? SensitiveDataRedactor::maskAccountNumber((string) $data['account_number'])
                : null;

            $account = FinancialAccount::query()->create([
                'user_id' => $owner->id,
                'chart_of_account_id' => $coa->id,
                'name' => trim($data['name']),
                'institution' => isset($data['institution']) ? trim((string) $data['institution']) : null,
                'account_type' => $accountType,
                'account_number_masked' => $masked,
                'currency_code' => (string) config('accountant.base_currency', 'IDR'),
                'opening_balance' => $openingBalance->toDatabaseString(),
                'opening_balance_date' => $openingBalance->isPositive()
                    ? ($data['opening_balance_date'] ?? now()->utc()->toDateString())
                    : ($data['opening_balance_date'] ?? null),
                'is_active' => true,
            ]);

            if ($openingBalance->isPositive()) {
                $equityCoa = ChartOfAccount::query()->forOwner($owner)->where('code', '3100')->firstOrFail();
                $effectiveDate = CarbonImmutable::createFromFormat(
                    'Y-m-d',
                    $account->opening_balance_date?->toDateString() ?? now()->utc()->toDateString(),
                    'UTC',
                )->startOfDay();

                $this->postingService->post(
                    $owner,
                    new PostJournalData(
                        entryDate: $effectiveDate,
                        description: "Opening balance for {$account->name}",
                        idempotencyKey: "opening-account:{$account->id}",
                        lines: [
                            new JournalLineData($coa->id, $openingBalance, MoneyDecimal::zero()),
                            new JournalLineData($equityCoa->id, MoneyDecimal::zero(), $openingBalance),
                        ],
                        currencyCode: $account->currency_code,
                    ),
                );
            }

            $this->audit->record(
                action: 'financial_account.created',
                actor: $owner,
                auditable: $account,
                newValues: [
                    'name' => $account->name,
                    'account_type' => $account->account_type->value,
                    'account_number_masked' => $account->account_number_masked,
                    'opening_balance' => $account->opening_balance,
                ],
            );

            return $account;
        });
    }

    /**
     * Permanently delete an unused zero-balance account, or archive it when
     * transactions, linked goals, imports, or an opening balance exist.
     */
    public function remove(User $owner, FinancialAccount $account): string
    {
        return DB::transaction(function () use ($owner, $account): string {
            $hasTransactions = Transaction::query()
                ->where(static function ($query) use ($account): void {
                    $query->where('financial_account_id', $account->id)
                        ->orWhere('destination_financial_account_id', $account->id);
                })
                ->exists();

            $hasGoals = DB::table('financial_goals')
                ->where('linked_financial_account_id', $account->id)
                ->exists();

            $hasImports = DB::table('import_batches')
                ->where('source_account_id', $account->id)
                ->exists();

            $hasOpeningBalance = MoneyDecimal::of((string) $account->opening_balance)->isPositive();

            if (! $hasTransactions && ! $hasGoals && ! $hasImports && ! $hasOpeningBalance) {
                $this->audit->record(
                    action: 'financial_account.deleted',
                    actor: $owner,
                    auditable: $account,
                    oldValues: [
                        'name' => $account->name,
                        'account_type' => $account->account_type->value,
                        'currency_code' => $account->currency_code,
                    ],
                );

                $account->delete();

                return 'deleted';
            }

            $oldActive = $account->is_active;
            $account->is_active = false;
            $account->save();

            $this->audit->record(
                action: 'financial_account.archived',
                actor: $owner,
                auditable: $account,
                oldValues: ['is_active' => $oldActive],
                newValues: ['is_active' => false],
            );

            return 'archived';
        });
    }

    public function computeLedgerBalance(FinancialAccount $account): MoneyDecimal
    {
        $row = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.user_id', $account->user_id)
            ->whereIn('journal_entries.status', [JournalStatus::Posted->value, JournalStatus::Reversed->value])
            ->where('journal_lines.chart_of_account_id', $account->chart_of_account_id)
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) AS total_debit, COALESCE(SUM(journal_lines.credit), 0) AS total_credit')
            ->first();

        $debit = MoneyDecimal::of((string) ($row->total_debit ?? '0.00'));
        $credit = MoneyDecimal::of((string) ($row->total_credit ?? '0.00'));

        return $debit->minus($credit);
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Auto-detects bank, e-wallet, and investment accounts mentioned in synced
 * financial emails and creates missing FinancialAccount rows with 0.00
 * opening balance (emails never disclose the owner's true balance).
 */
final class DiscoverAccountsCommand extends Command
{
    protected $signature = 'accountant:discover-accounts {--user= : Only discover for this user id}';

    protected $description = 'Create financial_accounts entries detected from synced financial emails (opening_balance 0.00).';

    /** @var array<string, array{name: string, institution: string, type: FinancialAccountType}> */
    private const KNOWN_SENDERS = [
        'bca.co.id' => ['name' => 'BCA', 'institution' => 'Bank Central Asia', 'type' => FinancialAccountType::Bank],
        'klikbca.com' => ['name' => 'BCA', 'institution' => 'Bank Central Asia', 'type' => FinancialAccountType::Bank],
        'bcadigital.co.id' => ['name' => 'blu by BCA Digital', 'institution' => 'BCA Digital', 'type' => FinancialAccountType::Bank],
        'bankmandiri.co.id' => ['name' => 'Mandiri', 'institution' => 'Bank Mandiri', 'type' => FinancialAccountType::Bank],
        'bri.co.id' => ['name' => 'BRI', 'institution' => 'Bank BRI', 'type' => FinancialAccountType::Bank],
        'bni.co.id' => ['name' => 'BNI', 'institution' => 'Bank BNI', 'type' => FinancialAccountType::Bank],
        'jago.com' => ['name' => 'Bank Jago', 'institution' => 'Bank Jago', 'type' => FinancialAccountType::Bank],
        'seabank.co.id' => ['name' => 'SeaBank', 'institution' => 'SeaBank Indonesia', 'type' => FinancialAccountType::Bank],
        'jenius.com' => ['name' => 'Jenius', 'institution' => 'Bank SMBC / Jenius', 'type' => FinancialAccountType::Bank],
        'ocbc.id' => ['name' => 'OCBC', 'institution' => 'Bank OCBC Indonesia', 'type' => FinancialAccountType::Bank],
        'bsi.co.id' => ['name' => 'BSI', 'institution' => 'Bank Syariah Indonesia', 'type' => FinancialAccountType::Bank],
        'bankbsi.co.id' => ['name' => 'BSI', 'institution' => 'Bank Syariah Indonesia', 'type' => FinancialAccountType::Bank],
        'cimbniaga.co.id' => ['name' => 'CIMB Niaga', 'institution' => 'CIMB Niaga', 'type' => FinancialAccountType::Bank],
        'permata.co.id' => ['name' => 'Permata', 'institution' => 'Bank Permata', 'type' => FinancialAccountType::Bank],
        'krom.id' => ['name' => 'Krom Bank', 'institution' => 'Krom Bank Indonesia', 'type' => FinancialAccountType::Bank],
        'superbank.id' => ['name' => 'Superbank', 'institution' => 'Superbank', 'type' => FinancialAccountType::Bank],
        'gopay.co.id' => ['name' => 'GoPay', 'institution' => 'GoPay', 'type' => FinancialAccountType::EWallet],
        'shopeepay.co.id' => ['name' => 'ShopeePay', 'institution' => 'ShopeePay', 'type' => FinancialAccountType::EWallet],
        'ovo.id' => ['name' => 'OVO', 'institution' => 'OVO', 'type' => FinancialAccountType::EWallet],
        'dana.id' => ['name' => 'DANA', 'institution' => 'DANA', 'type' => FinancialAccountType::EWallet],
        'linkaja.id' => ['name' => 'LinkAja', 'institution' => 'LinkAja', 'type' => FinancialAccountType::EWallet],
        'kredivo.com' => ['name' => 'Kredivo', 'institution' => 'Kredivo', 'type' => FinancialAccountType::Card],
        'akulaku.com' => ['name' => 'Akulaku', 'institution' => 'Akulaku', 'type' => FinancialAccountType::Card],
        'bibit.id' => ['name' => 'Bibit', 'institution' => 'Bibit', 'type' => FinancialAccountType::Investment],
        'ajaib.co.id' => ['name' => 'Ajaib', 'institution' => 'Ajaib', 'type' => FinancialAccountType::Investment],
    ];

    public function handle(): int
    {
        $users = User::query()
            ->when($this->option('user') !== null, fn ($q) => $q->whereKey((int) $this->option('user')))
            ->get();

        foreach ($users as $user) {
            $senders = SourceMessage::query()
                ->whereHas('connectedAccount', fn ($q) => $q->where('user_id', $user->id))
                ->distinct()
                ->pluck('sender');

            $discovered = [];
            foreach ($senders as $sender) {
                $domain = $this->extractDomain((string) $sender);
                if ($domain === null) {
                    continue;
                }
                foreach (self::KNOWN_SENDERS as $knownDomain => $spec) {
                    if ($domain === $knownDomain || str_ends_with($domain, '.'.$knownDomain)) {
                        $discovered[$spec['name']] = $spec;
                        break;
                    }
                }
            }

            $created = 0;
            foreach ($discovered as $spec) {
                $coaId = ChartOfAccount::query()
                    ->where('user_id', $user->id)
                    ->where('code', $spec['type']->defaultCoaCode())
                    ->value('id');

                $account = FinancialAccount::query()->firstOrCreate(
                    ['user_id' => $user->id, 'name' => $spec['name']],
                    [
                        'chart_of_account_id' => $coaId,
                        'institution' => $spec['institution'],
                        'account_type' => $spec['type'],
                        'currency_code' => (string) config('accountant.base_currency', 'IDR'),
                        'opening_balance' => '0.00',
                        'opening_balance_date' => now('Asia/Jakarta')->toDateString(),
                        'is_active' => true,
                    ],
                );
                if ($account->wasRecentlyCreated) {
                    $created++;
                }
            }

            $this->info("User {$user->id}: detected ".count($discovered)." account(s), created {$created}.");
        }

        return self::SUCCESS;
    }

    private function extractDomain(string $sender): ?string
    {
        $address = preg_match('/<([^>]+)>/', $sender, $m) === 1 ? $m[1] : $sender;
        $at = strrpos(trim($address), '@');

        return $at === false ? null : strtolower(trim(substr(trim($address), $at + 1)));
    }
}

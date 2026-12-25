<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Services;

use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Models\User;

final class EmailAccountResolver
{
    /**
     * @var list<array{patterns: list<string>, name: string, institution: string, type: FinancialAccountType}>
     */
    private const DEFINITIONS = [
        ['patterns' => ['bca.co.id', 'klikbca.com'], 'name' => 'BCA', 'institution' => 'Bank Central Asia', 'type' => FinancialAccountType::Bank],
        ['patterns' => ['jago.com'], 'name' => 'Bank Jago', 'institution' => 'Bank Jago', 'type' => FinancialAccountType::Bank],
        ['patterns' => ['seabank.co.id'], 'name' => 'SeaBank', 'institution' => 'SeaBank Indonesia', 'type' => FinancialAccountType::Bank],
        ['patterns' => ['ocbc.id'], 'name' => 'OCBC', 'institution' => 'OCBC Indonesia', 'type' => FinancialAccountType::Bank],
        ['patterns' => ['bankmandiri.co.id', 'mandiri.co.id'], 'name' => 'Mandiri', 'institution' => 'Bank Mandiri', 'type' => FinancialAccountType::Bank],
        ['patterns' => ['bni.co.id'], 'name' => 'BNI', 'institution' => 'Bank Negara Indonesia', 'type' => FinancialAccountType::Bank],
        ['patterns' => ['bri.co.id'], 'name' => 'BRI', 'institution' => 'Bank Rakyat Indonesia', 'type' => FinancialAccountType::Bank],
        ['patterns' => ['permatabank.co.id'], 'name' => 'Permata', 'institution' => 'Bank Permata', 'type' => FinancialAccountType::Bank],
        ['patterns' => ['bankbsi.co.id'], 'name' => 'BSI', 'institution' => 'Bank Syariah Indonesia', 'type' => FinancialAccountType::Bank],
        ['patterns' => ['jenius.com'], 'name' => 'Jenius', 'institution' => 'Bank BTPN Jenius', 'type' => FinancialAccountType::Bank],
        ['patterns' => ['gopay.co.id', 'gojek.com'], 'name' => 'GoPay', 'institution' => 'GoPay', 'type' => FinancialAccountType::EWallet],
        ['patterns' => ['ovo.id'], 'name' => 'OVO', 'institution' => 'OVO', 'type' => FinancialAccountType::EWallet],
        ['patterns' => ['dana.id'], 'name' => 'DANA', 'institution' => 'DANA', 'type' => FinancialAccountType::EWallet],
        ['patterns' => ['shopeepay.co.id'], 'name' => 'ShopeePay', 'institution' => 'ShopeePay', 'type' => FinancialAccountType::EWallet],
        ['patterns' => ['kredivo.com'], 'name' => 'Kredivo', 'institution' => 'Kredivo', 'type' => FinancialAccountType::Card],
        ['patterns' => ['bibit.id'], 'name' => 'Bibit', 'institution' => 'Bibit', 'type' => FinancialAccountType::Investment],
        ['patterns' => ['ajaib.co.id'], 'name' => 'Ajaib', 'institution' => 'Ajaib', 'type' => FinancialAccountType::Investment],
        ['patterns' => ['stockbit.com', 'stockbit.co.id'], 'name' => 'Stockbit', 'institution' => 'Stockbit', 'type' => FinancialAccountType::Investment],
        ['patterns' => ['pluang.com'], 'name' => 'Pluang', 'institution' => 'Pluang', 'type' => FinancialAccountType::Investment],
    ];

    public function __construct(
        private readonly FinancialAccountService $accountService,
    ) {}

    public function resolveForMessage(User $owner, SourceMessage $message): ?FinancialAccount
    {
        $sender = strtolower(trim((string) ($message->sender ?? '')));
        if ($sender === '') {
            return null;
        }

        foreach (self::DEFINITIONS as $def) {
            foreach ($def['patterns'] as $pattern) {
                if (! str_contains($sender, $pattern)) {
                    continue;
                }

                $existing = FinancialAccount::query()
                    ->forOwner($owner)
                    ->where('name', $def['name'])
                    ->first();

                if ($existing instanceof FinancialAccount) {
                    return $existing;
                }

                return $this->accountService->create($owner, [
                    'name' => $def['name'],
                    'institution' => $def['institution'],
                    'account_type' => $def['type'],
                ]);
            }
        }

        return null;
    }
}

<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Services;

use App\Domains\Ingestion\Models\SenderRegistry;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Models\User;
use Illuminate\Support\Str;

final class EmailAccountResolver
{
    /**
     * Known brand display-name overrides. This is a convenience map, NOT an allowlist;
     * unknown financial providers are discovered dynamically and persisted to SenderRegistry.
     *
     * @var list<array{patterns: list<string>, name: string, institution: string, type: FinancialAccountType}>
     */
    private const KNOWN_PROVIDERS = [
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

    /**
     * Generic personal webmail domains should never become discovered financial providers.
     *
     * @var list<string>
     */
    private const IGNORED_WEBMAIL_DOMAINS = [
        'gmail.com',
        'googlemail.com',
        'yahoo.com',
        'yahoo.co.id',
        'outlook.com',
        'hotmail.com',
        'live.com',
        'icloud.com',
    ];

    public function __construct(
        private readonly FinancialAccountService $accountService,
    ) {}

    public function resolveForMessage(User $owner, SourceMessage $message): ?FinancialAccount
    {
        $rawSender = trim((string) ($message->sender ?? ''));
        if ($rawSender === '') {
            return null;
        }

        $senderLower = strtolower($rawSender);

        // 1. Known brand fast-path.
        foreach (self::KNOWN_PROVIDERS as $def) {
            foreach ($def['patterns'] as $pattern) {
                if (str_contains($senderLower, $pattern)) {
                    return $this->findOrCreateAccount($owner, $def['name'], $def['institution'], $def['type']);
                }
            }
        }

        // 2. Universal dynamic discovery for any unseen bank, e-wallet, fintech, broker, or platform.
        $domain = $this->extractSenderDomain($rawSender);
        if ($domain === null || in_array($domain, self::IGNORED_WEBMAIL_DOMAINS, true)) {
            return null;
        }

        $rootDomain = $this->normalizeRootDomain($domain);
        $name = $this->deriveProviderName($rawSender, $rootDomain);
        $type = $this->classifyProviderType($rawSender, $rootDomain, (string) ($message->subject ?? ''));

        $this->persistDiscoveredProvider($name, $rootDomain, $type);

        return $this->findOrCreateAccount($owner, $name, $name, $type);
    }

    private function findOrCreateAccount(
        User $owner,
        string $name,
        string $institution,
        FinancialAccountType $type,
    ): FinancialAccount {
        $existing = FinancialAccount::query()
            ->forOwner($owner)
            ->where('name', $name)
            ->first();

        if ($existing instanceof FinancialAccount) {
            return $existing;
        }

        return $this->accountService->create($owner, [
            'name' => $name,
            'institution' => $institution,
            'account_type' => $type,
        ]);
    }

    private function persistDiscoveredProvider(string $name, string $rootDomain, FinancialAccountType $type): void
    {
        $slug = Str::slug($rootDomain);
        if ($slug === '') {
            return;
        }

        $kind = match ($type) {
            FinancialAccountType::EWallet => 'ewallet',
            FinancialAccountType::Investment => 'investment',
            FinancialAccountType::Card => 'card',
            default => 'bank',
        };

        SenderRegistry::query()->firstOrCreate(
            ['slug' => $slug],
            [
                'name' => $name,
                'kind' => $kind,
                'from_patterns' => [$rootDomain],
                'subject_patterns' => ['receipt', 'invoice', 'payment', 'transaction', 'transaksi', 'pembayaran', 'transfer', 'statement', 'mutasi'],
                'parser_class' => null,
                'parser_version' => 1,
                'is_active' => true,
            ],
        );
    }

    private function extractSenderDomain(string $sender): ?string
    {
        $address = $sender;
        if (preg_match('/<([^>]+)>/', $sender, $matches) === 1) {
            $address = $matches[1];
        }

        $atPos = strrpos(trim($address), '@');
        if ($atPos === false) {
            return null;
        }

        $domain = strtolower(trim(substr(trim($address), $atPos + 1), " \t\n\r\0\x0B>"));

        return $domain !== '' && str_contains($domain, '.') ? $domain : null;
    }

    private function normalizeRootDomain(string $domain): string
    {
        $parts = explode('.', $domain);
        $count = count($parts);
        if ($count <= 2) {
            return $domain;
        }

        $lastTwo = $parts[$count - 2].'.'.$parts[$count - 1];
        if (in_array($lastTwo, ['co.id', 'co.uk', 'co.jp', 'com.au', 'com.sg', 'com.my', 'or.id', 'ac.id', 'go.id'], true)) {
            return implode('.', array_slice($parts, -3));
        }

        return implode('.', array_slice($parts, -2));
    }

    private function deriveProviderName(string $rawSender, string $rootDomain): string
    {
        if (preg_match('/^\s*"?([^"<]+?)"?\s*</', $rawSender, $matches) === 1) {
            $display = trim($matches[1]);
            $display = (string) preg_replace('/\s*[-–|].*$/', '', $display);
            $display = trim($display);
            if ($display !== '' && mb_strlen($display) >= 2 && mb_strlen($display) <= 60 && ! str_contains($display, '@')) {
                return $display;
            }
        }

        $label = explode('.', $rootDomain)[0];
        $label = str_replace(['-', '_'], ' ', $label);

        return mb_substr(ucwords($label), 0, 60);
    }

    private function classifyProviderType(string $rawSender, string $rootDomain, string $subject): FinancialAccountType
    {
        $haystack = strtolower($rawSender.' '.$rootDomain.' '.$subject);

        if (preg_match('/(invest|broker|securit|trade|trading|stock|equity|fund|capital|wealth|crypto|exchange|dividend|redemption)/i', $haystack) === 1) {
            return FinancialAccountType::Investment;
        }

        if (preg_match('/(wallet|ewallet|e-wallet|gopay|paylater|\bpay\b|payment|remit|venmo|cashapp|revolut|wise)/i', $haystack) === 1) {
            return FinancialAccountType::EWallet;
        }

        if (preg_match('/(\bcard\b|credit|debit|visa|mastercard|amex)/i', $haystack) === 1) {
            return FinancialAccountType::Card;
        }

        return FinancialAccountType::Bank;
    }
}

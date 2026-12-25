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
     * Convenience display-name overrides for common initial providers when the registry
     * table has not been seeded yet. Never a required list or processing boundary.
     *
     * @var list<array{patterns: list<string>, name: string, institution: string, type: FinancialAccountType}>
     */
    private const INITIAL_DISPLAY_MAP = [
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
     * Personal webmail domains are never treated as financial institutions.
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

        $domain = $this->extractSenderDomain($rawSender);
        if ($domain === null || in_array($domain, self::IGNORED_WEBMAIL_DOMAINS, true)) {
            return null;
        }

        // 1. Check exact domain match against known initial providers (domain-only, NEVER display name).
        foreach (self::INITIAL_DISPLAY_MAP as $def) {
            foreach ($def['patterns'] as $pattern) {
                if ($domain === $pattern || str_ends_with($domain, '.'.$pattern)) {
                    $registry = $this->lookupInRegistry($domain);
                    if ($registry instanceof SenderRegistry && ! $registry->isTrusted()) {
                        return null;
                    }

                    return $this->findOrCreateAccount($owner, $def['name'], $def['institution'], $def['type']);
                }
            }
        }

        // 2. Known Registry Lookup (adaptive knowledge stored in sender_registry table).
        $registryMatch = $this->lookupInRegistry($domain);
        if ($registryMatch instanceof SenderRegistry) {
            // Only explicitly trusted providers may auto-create or bind a financial account.
            if (! $registryMatch->isTrusted()) {
                return null;
            }

            $type = $this->typeFromRegistryKind($registryMatch->kind);

            return $this->findOrCreateAccount($owner, $registryMatch->name, $registryMatch->name, $type);
        }

        // 3. Dynamic Sender Discovery: ALWAYS store as 'discovered' or 'suspicious' (spoofed display name),
        // NEVER automatically trusted and NEVER automatically creates a FinancialAccount.
        $rootDomain = $this->normalizeRootDomain($domain);
        $name = $this->deriveProviderName($rawSender, $rootDomain);
        $signals = implode(' ', array_filter([
            $rawSender,
            $rootDomain,
            (string) ($message->subject ?? ''),
            (string) ($message->snippet ?? ''),
            mb_substr((string) ($message->body_encrypted ?? ''), 0, 2000),
        ]));
        $type = $this->classifyProviderType($signals);
        $kind = $this->classifyRegistryKind($signals, $type);
        $isSpoofedDisplayName = $this->claimsKnownBankWithoutMatchingDomain($rawSender, $domain);

        $this->persistDiscoveredProvider(
            $name,
            $rootDomain,
            $type,
            $isSpoofedDisplayName ? SenderRegistry::TRUST_SUSPICIOUS : SenderRegistry::TRUST_DISCOVERED,
            $isSpoofedDisplayName ? 'Display name claims a known financial institution from an unmatched domain.' : null,
            $kind,
        );

        return null;
    }

    public function trustStatusForMessage(SourceMessage $message): string
    {
        $rawSender = trim((string) ($message->sender ?? ''));
        $domain = $rawSender !== '' ? $this->extractSenderDomain($rawSender) : null;
        if ($domain === null || in_array($domain, self::IGNORED_WEBMAIL_DOMAINS, true)) {
            return SenderRegistry::TRUST_DISCOVERED;
        }

        $registryMatch = $this->lookupInRegistry($domain);
        if ($registryMatch instanceof SenderRegistry) {
            return $registryMatch->trust_status;
        }

        foreach (self::INITIAL_DISPLAY_MAP as $def) {
            foreach ($def['patterns'] as $pattern) {
                if ($domain === $pattern || str_ends_with($domain, '.'.$pattern)) {
                    return SenderRegistry::TRUST_TRUSTED;
                }
            }
        }

        if ($this->claimsKnownBankWithoutMatchingDomain($rawSender, $domain)) {
            return SenderRegistry::TRUST_SUSPICIOUS;
        }

        return SenderRegistry::TRUST_DISCOVERED;
    }

    public function isUntrustedMessage(SourceMessage $message): bool
    {
        return $this->trustStatusForMessage($message) !== SenderRegistry::TRUST_TRUSTED;
    }

    private function lookupInRegistry(string $domain): ?SenderRegistry
    {
        $entries = SenderRegistry::query()
            ->orderByDesc('id')
            ->get();

        foreach ($entries as $entry) {
            foreach ((array) ($entry->from_patterns ?? []) as $pattern) {
                $pattern = strtolower(trim((string) $pattern));
                if ($pattern === '') {
                    continue;
                }

                if ($domain === $pattern || str_ends_with($domain, '.'.$pattern)) {
                    return $entry;
                }
            }
        }

        return null;
    }

    private function claimsKnownBankWithoutMatchingDomain(string $rawSender, string $domain): bool
    {
        if (preg_match('/^\s*"?([^"<]+?)"?\s*</', $rawSender, $matches) !== 1) {
            return false;
        }

        $displayLower = strtolower(trim($matches[1]));
        if ($displayLower === '') {
            return false;
        }

        foreach (self::INITIAL_DISPLAY_MAP as $def) {
            $brandLower = strtolower($def['name']);
            $matchesBrand = preg_match('/\b'.preg_quote($brandLower, '/').'\b/i', $displayLower) === 1;
            if (! $matchesBrand) {
                continue;
            }

            foreach ($def['patterns'] as $pattern) {
                if ($domain === $pattern || str_ends_with($domain, '.'.$pattern)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }

    private function typeFromRegistryKind(string $kind): FinancialAccountType
    {
        return match (strtolower(trim($kind))) {
            'ewallet', 'wallet' => FinancialAccountType::EWallet,
            'investment', 'broker' => FinancialAccountType::Investment,
            'card', 'credit_card' => FinancialAccountType::Card,
            default => FinancialAccountType::Bank,
        };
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

    private function persistDiscoveredProvider(
        string $name,
        string $rootDomain,
        FinancialAccountType $type,
        string $trustStatus = SenderRegistry::TRUST_DISCOVERED,
        ?string $notes = null,
        ?string $kindOverride = null,
    ): void {
        $slug = Str::slug($rootDomain);
        if ($slug === '') {
            return;
        }

        $kind = $kindOverride ?? match ($type) {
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
                'is_active' => $trustStatus === SenderRegistry::TRUST_DISCOVERED,
                'trust_status' => $trustStatus,
                'trust_notes' => $notes,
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

    private function classifyProviderType(string $signals): FinancialAccountType
    {
        $haystack = strtolower($signals);

        if (preg_match('/(invest|broker|securit|trade|trading|stock|equity|fund|capital|wealth|crypto|exchange|dividend|redemption|mutual fund|reksa dana)/i', $haystack) === 1) {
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

    private function classifyRegistryKind(string $signals, FinancialAccountType $fallbackType): string
    {
        $haystack = strtolower($signals);

        return match (true) {
            preg_match('/\b(bpjs|pajak|djp|tax|npwp|samsat|pbb|kemenkeu)\b/i', $haystack) === 1 => 'tax_bpjs',
            preg_match('/\b(pln|listrik|pdam|pgn|gas|air minum|tagihan air)\b/i', $haystack) === 1 => 'utility',
            preg_match('/\b(telkomsel|indosat|xl ?axiata|smartfren|tri|indihome|biznet|myrepublic|first ?media|telco|telekomunikasi|kuota|pulsa)\b/i', $haystack) === 1 => 'telco',
            preg_match('/\b(asuransi|insurance|premi|polis|prudential|allianz|axa|manulife|sinarmas msig)\b/i', $haystack) === 1 => 'insurance',
            preg_match('/\b(p2p|pinjol|lending|pinjaman|cicilan|angsuran|kredit|multifinance|leasing|adira|fif|baf)\b/i', $haystack) === 1 => 'p2p_lending',
            preg_match('/\b(payment gateway|xendit|midtrans|doku|faspay|oy!|duitku|tripay|settlement|merchant payout)\b/i', $haystack) === 1 => 'payment_gateway',
            preg_match('/\b(marketplace|tokopedia|shopee|lazada|blibli|bukalapak|tiktok shop|e-?commerce)\b/i', $haystack) === 1 => 'marketplace',
            default => match ($fallbackType) {
                FinancialAccountType::EWallet => 'ewallet',
                FinancialAccountType::Investment => 'investment',
                FinancialAccountType::Card => 'card',
                default => 'bank',
            },
        };
    }
}

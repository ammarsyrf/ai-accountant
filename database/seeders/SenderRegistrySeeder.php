<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Ingestion\Models\SenderRegistry;
use Illuminate\Database\Seeder;

final class SenderRegistrySeeder extends Seeder
{
    public function run(): void
    {
        $senders = [
            [
                'slug' => 'ocbc',
                'name' => 'Bank OCBC Indonesia',
                'kind' => 'bank',
                'from_patterns' => ['ocbc.id', 'ocbcnisp.com'],
                'subject_patterns' => ['transaksi', 'kartu kredit', 'debit', 'notifikasi'],
                'parser_class' => null,
                'parser_version' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'gopay',
                'name' => 'GoPay',
                'kind' => 'ewallet',
                'from_patterns' => ['gopay.co.id'],
                'subject_patterns' => ['pembayaran', 'top up', 'transfer'],
                'parser_class' => null,
                'parser_version' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'gojek',
                'name' => 'Gojek / GoFood',
                'kind' => 'marketplace',
                'from_patterns' => ['gojek.com'],
                'subject_patterns' => ['receipt', 'struk', 'order'],
                'parser_class' => null,
                'parser_version' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'bca',
                'name' => 'Bank Central Asia (BCA)',
                'kind' => 'bank',
                'from_patterns' => ['bca.co.id', 'klikbca.com', 'bcadigital.co.id', 'bludigital.id'],
                'subject_patterns' => ['internet transaction journal', 'informasi transaksi', 'e-statement'],
                'parser_class' => null,
                'parser_version' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'jago',
                'name' => 'Bank Jago',
                'kind' => 'bank',
                'from_patterns' => ['jago.com'],
                'subject_patterns' => ['membayar', 'transaksi', 'kantong'],
                'parser_class' => null,
                'parser_version' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'major-banks-id',
                'name' => 'Bank Lainnya (ID)',
                'kind' => 'bank',
                'from_patterns' => [
                    'bankmandiri.co.id', 'bri.co.id', 'bni.co.id', 'permata.co.id',
                    'cimbniaga.co.id', 'jenius.com', 'seabank.co.id', 'bsi.co.id',
                    'bankbsi.co.id', 'btn.co.id', 'danamon.co.id', 'maybank.co.id',
                    'bankmayapada.com', 'panin.co.id', 'uob.co.id', 'krom.id', 'superbank.id',
                ],
                'subject_patterns' => ['transaksi', 'transfer', 'pembayaran', 'mutasi'],
                'parser_class' => null,
                'parser_version' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'ewallets-id',
                'name' => 'E-Wallet & Paylater (ID)',
                'kind' => 'ewallet',
                'from_patterns' => ['ovo.id', 'dana.id', 'shopeepay.co.id', 'linkaja.id', 'kredivo.com', 'akulaku.com'],
                'subject_patterns' => ['pembayaran', 'tagihan', 'transaksi', 'struk'],
                'parser_class' => null,
                'parser_version' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'marketplaces-id',
                'name' => 'Marketplace & Transport (ID)',
                'kind' => 'marketplace',
                'from_patterns' => ['shopee.co.id', 'tokopedia.com', 'grab.com', 'blibli.com', 'lazada.co.id', 'bukalapak.com'],
                'subject_patterns' => ['receipt', 'struk', 'order', 'pesanan', 'pembayaran'],
                'parser_class' => null,
                'parser_version' => 1,
                'is_active' => true,
            ],
            [
                'slug' => 'payment-gateways',
                'name' => 'Payment Gateways & Investasi',
                'kind' => 'bank',
                'from_patterns' => ['stripe.com', 'paypal.com', 'xendit.co', 'midtrans.com', 'bibit.id', 'ajaib.co.id', 'stockbit.com', 'stockbit.co.id', 'pluang.com'],
                'subject_patterns' => ['receipt', 'invoice', 'payment', 'transaksi'],
                'parser_class' => null,
                'parser_version' => 1,
                'is_active' => true,
            ],
        ];

        // Initial seed knowledge only — NEVER an allowlist or overwrite gate.
        // Using firstOrCreate guarantees dynamic discoveries and user/system updates survive re-seeding.
        foreach ($senders as $sender) {
            SenderRegistry::query()->firstOrCreate(
                ['slug' => $sender['slug']],
                [
                    ...$sender,
                    'trust_status' => SenderRegistry::TRUST_TRUSTED,
                ],
            );
        }
    }
}

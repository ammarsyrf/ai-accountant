<?php

declare(strict_types=1);

use App\Domains\Ingestion\Enums\SourceMessageStatus;
use App\Domains\Ingestion\Models\SenderRegistry;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Ingestion\Services\EmailAccountResolver;
use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Models\User;

it('classifies unseen Indonesian providers across utility, telco, insurance, p2p_lending, tax_bpjs, and payment_gateway while keeping them discovered (untrusted)', function (): void {
    $owner = User::factory()->create();
    $resolver = app(EmailAccountResolver::class);
    $conn = ConnectedAccount::query()->create([
        'user_id' => $owner->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Owner Gmail',
        'email_address' => 'owner@example.test',
        'status' => ConnectionStatus::Active,
    ]);

    $samples = [
        ['sender' => 'Listrik Daerah <billing@energi-daerah.co.id>', 'subject' => 'Tagihan listrik PLN bulanan', 'slug' => 'energi-daerahcoid', 'kind' => 'utility'],
        ['sender' => 'NetFiber <info@netfiber.id>', 'subject' => 'Pembayaran internet Biznet berhasil', 'slug' => 'netfiberid', 'kind' => 'telco'],
        ['sender' => 'Proteksi <polis@proteksi-sehat.co.id>', 'subject' => 'Bukti bayar premi asuransi', 'slug' => 'proteksi-sehatcoid', 'kind' => 'insurance'],
        ['sender' => 'DanaCepat <cs@danacepat.co.id>', 'subject' => 'Bukti pembayaran angsuran pinjaman', 'slug' => 'danacepatcoid', 'kind' => 'p2p_lending'],
        ['sender' => 'BPJS Info <noreply@layanan-bpjs.example>', 'subject' => 'Pembayaran iuran BPJS berhasil', 'slug' => 'layanan-bpjsexample', 'kind' => 'tax_bpjs'],
        ['sender' => 'Gateway <settlement@paygate-id.example>', 'subject' => 'Merchant payout settlement report', 'slug' => 'paygate-idexample', 'kind' => 'payment_gateway'],
    ];

    foreach ($samples as $idx => $sample) {
        $msg = SourceMessage::query()->create([
            'connected_account_id' => $conn->id,
            'external_message_id' => "p5-{$idx}",
            'sender' => $sample['sender'],
            'subject' => $sample['subject'],
            'payload_hash' => hash('sha256', "p5-{$idx}"),
            'processing_status' => SourceMessageStatus::Queued,
        ]);

        // Must NOT auto-create a trusted FinancialAccount!
        expect($resolver->resolveForMessage($owner, $msg))->toBeNull();

        $row = SenderRegistry::query()->where('slug', $sample['slug'])->first();
        expect($row)->not->toBeNull()
            ->and($row?->kind)->toBe($sample['kind'])
            ->and($row?->trust_status)->toBe(SenderRegistry::TRUST_DISCOVERED);
    }
});

<?php

declare(strict_types=1);

use App\Domains\Ingestion\Enums\SourceMessageStatus;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Ingestion\Services\EmailAccountResolver;
use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Models\User;

it('auto-creates and reuses owner financial accounts from known bank senders', function (): void {
    $user = User::factory()->create();
    $connected = ConnectedAccount::query()->create([
        'user_id' => $user->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Owner Gmail',
        'email_address' => 'owner@example.test',
        'status' => ConnectionStatus::Active,
    ]);

    $resolver = app(EmailAccountResolver::class);

    $msg1 = SourceMessage::query()->create([
        'connected_account_id' => $connected->id,
        'external_message_id' => 'msg-bca-1',
        'sender' => 'BCA <bca@bca.co.id>',
        'subject' => 'Internet Transaction Journal',
        'payload_hash' => hash('sha256', 'msg-bca-1'),
        'processing_status' => SourceMessageStatus::Queued,
    ]);

    $msg2 = SourceMessage::query()->create([
        'connected_account_id' => $connected->id,
        'external_message_id' => 'msg-bca-2',
        'sender' => 'PasporBCA@klikbca.com',
        'subject' => 'Informasi Transaksi Online - Debit BCA [BERHASIL]',
        'payload_hash' => hash('sha256', 'msg-bca-2'),
        'processing_status' => SourceMessageStatus::Queued,
    ]);

    $msg3 = SourceMessage::query()->create([
        'connected_account_id' => $connected->id,
        'external_message_id' => 'msg-jago-1',
        'sender' => 'Jago <noreply@jago.com>',
        'subject' => 'Kamu telah membayar ke Domainesia',
        'payload_hash' => hash('sha256', 'msg-jago-1'),
        'processing_status' => SourceMessageStatus::Queued,
    ]);

    $first = $resolver->resolveForMessage($user, $msg1);
    $second = $resolver->resolveForMessage($user, $msg2);
    $third = $resolver->resolveForMessage($user, $msg3);

    expect($first)->not->toBeNull()
        ->and($first?->name)->toBe('BCA')
        ->and($second?->id)->toBe($first?->id)
        ->and($third?->name)->toBe('Bank Jago')
        ->and(FinancialAccount::query()->forOwner($user)->count())->toBe(2);
});

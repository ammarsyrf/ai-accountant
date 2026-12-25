<?php

declare(strict_types=1);

use App\Domains\Ingestion\DTOs\FetchedEmailMessage;
use App\Domains\Ingestion\Enums\SourceMessageStatus;
use App\Domains\Ingestion\Models\SenderRegistry;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Ingestion\Services\EmailAccountResolver;
use App\Domains\Ingestion\Services\EmailRelevanceFilter;
use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Models\User;
use Database\Seeders\SenderRegistrySeeder;

it('preserves dynamic discoveries when SenderRegistrySeeder is re-run and recognizes unseen global providers', function (): void {
    $this->seed(SenderRegistrySeeder::class);

    $filter = app(EmailRelevanceFilter::class);
    $resolver = app(EmailAccountResolver::class);
    $user = User::factory()->create();

    $connected = ConnectedAccount::query()->create([
        'user_id' => $user->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Global User Gmail',
        'email_address' => 'global@example.test',
        'status' => ConnectionStatus::Active,
    ]);

    // 1. Existing known provider (BCA) keeps working.
    $bcaMsg = SourceMessage::query()->create([
        'connected_account_id' => $connected->id,
        'external_message_id' => 'known-bca-1',
        'sender' => 'BCA <bca@bca.co.id>',
        'subject' => 'Internet Transaction Journal',
        'payload_hash' => hash('sha256', 'known-bca-1'),
        'processing_status' => SourceMessageStatus::Queued,
    ]);
    expect($resolver->resolveForMessage($user, $bcaMsg)?->name)->toBe('BCA');

    // 2. Unregistered global digital wallet (never in any static list or seeder).
    $unseenWallet = new FetchedEmailMessage(
        externalMessageId: 'unseen-wallet-1',
        threadId: null,
        sender: 'NovaPay Global <receipts@mail.novapay-global.io>',
        subject: 'Payment Receipt #NP-88412',
        receivedAt: null,
        snippet: 'You paid USD 42.50 to Cloud Hosting.',
        attachments: [],
        body: 'Thank you for your payment of USD 42.50 on 2026-12-25.',
    );

    expect($filter->isRelevant($unseenWallet))->toBeTrue();

    $walletMsg = SourceMessage::query()->create([
        'connected_account_id' => $connected->id,
        'external_message_id' => $unseenWallet->externalMessageId,
        'sender' => $unseenWallet->sender,
        'subject' => $unseenWallet->subject,
        'snippet' => $unseenWallet->snippet,
        'body_encrypted' => $unseenWallet->body,
        'payload_hash' => $unseenWallet->payloadHash(),
        'processing_status' => SourceMessageStatus::Queued,
    ]);

    $walletAccount = $resolver->resolveForMessage($user, $walletMsg);
    expect($walletAccount)->not->toBeNull()
        ->and($walletAccount?->name)->toBe('NovaPay Global')
        ->and($walletAccount?->account_type)->toBe(FinancialAccountType::EWallet)
        ->and(SenderRegistry::query()->where('slug', 'novapay-globalio')->exists())->toBeTrue();

    // 3. Unregistered broker classified from body signal only (not in sender/domain/subject).
    $bodySignalMsg = SourceMessage::query()->create([
        'connected_account_id' => $connected->id,
        'external_message_id' => 'unseen-body-1',
        'sender' => 'Atlas Portal <alerts@atlas-portal.eu>',
        'subject' => 'Activity Confirmation',
        'snippet' => 'Confirmed EUR 120.00.',
        'body_encrypted' => 'Your mutual fund redemption of EUR 120.00 has settled.',
        'payload_hash' => hash('sha256', 'unseen-body-1'),
        'processing_status' => SourceMessageStatus::Queued,
    ]);

    $atlasAccount = $resolver->resolveForMessage($user, $bodySignalMsg);
    expect($atlasAccount)->not->toBeNull()
        ->and($atlasAccount?->name)->toBe('Atlas Portal')
        ->and($atlasAccount?->account_type)->toBe(FinancialAccountType::Investment)
        ->and(SenderRegistry::query()->where('slug', 'atlas-portaleu')->exists())->toBeTrue();

    // 4. Re-running SenderRegistrySeeder must NOT overwrite or delete discovered providers.
    SenderRegistry::query()->where('slug', 'bca')->update(['name' => 'BCA Custom Knowledge']);
    $this->seed(SenderRegistrySeeder::class);

    expect(SenderRegistry::query()->where('slug', 'novapay-globalio')->exists())->toBeTrue()
        ->and(SenderRegistry::query()->where('slug', 'atlas-portaleu')->exists())->toBeTrue()
        ->and(SenderRegistry::query()->where('slug', 'bca')->value('name'))->toBe('BCA Custom Knowledge');

    // 5. Re-running discovery reuses the same accounts (no duplicates).
    $reused = $resolver->resolveForMessage($user, $walletMsg);
    expect($reused?->id)->toBe($walletAccount?->id)
        ->and(FinancialAccount::query()->forOwner($user)->count())->toBe(3);

    // 6. Non-financial emails and spoofed domains without monetary evidence remain rejected.
    $spam = new FetchedEmailMessage(
        externalMessageId: 'spam-1',
        threadId: null,
        sender: 'Evil Spoof <evil@bca.co.id.evil.com>',
        subject: 'Invoice available',
        receivedAt: null,
        snippet: 'Click here to verify your order.',
        attachments: [],
    );
    $personal = new FetchedEmailMessage(
        externalMessageId: 'personal-1',
        threadId: null,
        sender: 'Friend <friend@example.net>',
        subject: 'Weekend trip photos',
        receivedAt: null,
        snippet: 'Here are the pictures from Bandung.',
        attachments: [],
    );

    expect($filter->isRelevant($spam))->toBeFalse()
        ->and($filter->isRelevant($personal))->toBeFalse();
});

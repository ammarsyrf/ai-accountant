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

it('accepts, dynamically classifies, and persists completely unseen financial providers without manual registration', function (): void {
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

    // 1. Unregistered global digital wallet (never in any static list or seeder).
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

    // 2. Unregistered international investment broker (never registered anywhere).
    $unseenBroker = new FetchedEmailMessage(
        externalMessageId: 'unseen-broker-1',
        threadId: null,
        sender: 'Apex Securities <statements@apexsecurities.co.uk>',
        subject: 'Dividend Statement',
        receivedAt: null,
        snippet: 'Dividend credited: GBP 120.00.',
        attachments: [],
        body: 'Your account received a dividend payment of GBP 120.00.',
    );

    expect($filter->isRelevant($unseenBroker))->toBeTrue();

    $brokerMsg = SourceMessage::query()->create([
        'connected_account_id' => $connected->id,
        'external_message_id' => $unseenBroker->externalMessageId,
        'sender' => $unseenBroker->sender,
        'subject' => $unseenBroker->subject,
        'snippet' => $unseenBroker->snippet,
        'body_encrypted' => $unseenBroker->body,
        'payload_hash' => $unseenBroker->payloadHash(),
        'processing_status' => SourceMessageStatus::Queued,
    ]);

    $brokerAccount = $resolver->resolveForMessage($user, $brokerMsg);
    expect($brokerAccount)->not->toBeNull()
        ->and($brokerAccount?->name)->toBe('Apex Securities')
        ->and($brokerAccount?->account_type)->toBe(FinancialAccountType::Investment)
        ->and(SenderRegistry::query()->where('slug', 'apexsecuritiescouk')->exists())->toBeTrue();

    // 3. Re-running discovery reuses the same account and SenderRegistry row (idempotent).
    $reused = $resolver->resolveForMessage($user, $walletMsg);
    expect($reused?->id)->toBe($walletAccount?->id)
        ->and(FinancialAccount::query()->forOwner($user)->count())->toBe(2);

    // 4. Non-financial spam/spoof without explicit monetary transaction evidence is still rejected.
    $spam = new FetchedEmailMessage(
        externalMessageId: 'spam-1',
        threadId: null,
        sender: 'Evil Spoof <evil@bca.co.id.evil.com>',
        subject: 'Invoice available',
        receivedAt: null,
        snippet: 'Click here to verify your order.',
        attachments: [],
    );

    expect($filter->isRelevant($spam))->toBeFalse();
});

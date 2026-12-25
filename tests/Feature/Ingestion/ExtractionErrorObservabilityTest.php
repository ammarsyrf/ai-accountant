<?php

declare(strict_types=1);

use App\Domains\AI\Contracts\AiProviderContract;
use App\Domains\AI\DTOs\AiExtractionResponse;
use App\Domains\AI\Enums\ExtractionValidationStatus;
use App\Domains\AI\Models\ExtractionItem;
use App\Domains\AI\Models\ExtractionResult;
use App\Domains\Ingestion\Enums\SourceMessageStatus;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Ingestion\Services\EmailTransactionProcessor;
use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Support\Facades\Log;

it('reuses existing extraction items on retry and never duplicates them', function (): void {
    $user = User::factory()->create();
    $account = ConnectedAccount::query()->create([
        'user_id' => $user->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Owner Gmail',
        'email_address' => 'owner@example.test',
        'status' => ConnectionStatus::Active,
    ]);

    $msg = SourceMessage::query()->create([
        'connected_account_id' => $account->id,
        'external_message_id' => 'retry-msg-1',
        'sender' => 'BCA <bca@bca.co.id>',
        'subject' => 'Internet Transaction Journal',
        'body_encrypted' => 'Nominal: IDR 50,000.00 SECRET_TOKEN_SHOULD_NOT_LOG',
        'payload_hash' => hash('sha256', 'retry-msg-1'),
        'processing_status' => SourceMessageStatus::Queued,
    ]);

    $existingResult = ExtractionResult::query()->create([
        'user_id' => $user->id,
        'source_message_id' => $msg->id,
        'provider' => 'template',
        'model' => 'v1',
        'prompt_version' => 'v2',
        'schema_version' => '2.0',
        'validation_status' => ExtractionValidationStatus::Valid,
        'processed_at' => now(),
    ]);

    ExtractionItem::query()->create([
        'extraction_result_id' => $existingResult->id,
        'user_id' => $user->id,
        'transaction_type' => 'expense',
        'merchant' => 'Test Merchant',
        'transaction_date' => '2026-12-25',
        'amount' => '50000.00',
        'currency' => 'IDR',
        'description' => 'Test Merchant',
        'validation_status' => 'valid',
    ]);

    $processed = app(EmailTransactionProcessor::class)->processQueuedForAccount($account);

    expect($processed)->toBe(1)
        ->and($msg->fresh()->processing_status)->toBe(SourceMessageStatus::Processed)
        ->and(ExtractionResult::query()->where('source_message_id', $msg->id)->count())->toBe(1)
        ->and(ExtractionItem::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('logs structured metadata without sensitive body content when an extraction fails', function (): void {
    Log::spy();

    $user = User::factory()->create();
    $account = ConnectedAccount::query()->create([
        'user_id' => $user->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Owner Gmail',
        'email_address' => 'owner@example.test',
        'status' => ConnectionStatus::Active,
    ]);

    $msg = SourceMessage::query()->create([
        'connected_account_id' => $account->id,
        'external_message_id' => 'fail-msg-1',
        'sender' => 'Unknown <test@unknown-bank.example>',
        'subject' => 'Transaction Notice',
        'body_encrypted' => 'SUPER_SECRET_PASSWORD_999',
        'payload_hash' => hash('sha256', 'fail-msg-1'),
        'processing_status' => SourceMessageStatus::Queued,
    ]);

    config([
        'ai.enabled' => true,
        'ai.gemini.api_key' => 'test-key',
    ]);

    app()->bind(AiProviderContract::class, function () {
        return new class implements AiProviderContract
        {
            public function provider(): string
            {
                return 'failing-stub';
            }

            public function extractStructured(string $untrustedText, array $context = []): AiExtractionResponse
            {
                throw new RuntimeException('boom SUPER_SECRET_PASSWORD_999');
            }
        };
    });

    app(EmailTransactionProcessor::class)->processQueuedForAccount($account);

    expect($msg->fresh()->processing_status)->toBe(SourceMessageStatus::Failed);

    Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context): bool {
        $encoded = json_encode($context) ?: '';

        return $message === 'Email transaction processing failed.'
            && isset($context['source_message_id'], $context['connected_account_id'], $context['stage'])
            && ! str_contains($encoded, 'SUPER_SECRET_PASSWORD_999');
    });
});

<?php

declare(strict_types=1);

use App\Domains\AI\Enums\ExtractionValidationStatus;
use App\Domains\AI\Models\ExtractionItem;
use App\Domains\AI\Models\ExtractionResult;
use App\Domains\Accounting\Enums\AccountType;
use App\Domains\Accounting\Enums\JournalEntryStatus;
use App\Domains\Accounting\Models\AccountingPeriod;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Accounting\Models\JournalLine;
use App\Domains\Documents\Enums\DocumentStatus;
use App\Domains\Documents\Enums\DocumentType;
use App\Domains\Documents\Models\Document;
use App\Domains\Ingestion\Connectors\GmailMessageFetcher;
use App\Domains\Ingestion\DTOs\FetchedEmailMessage;
use App\Domains\Ingestion\Enums\SourceMessageStatus;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Ingestion\Services\EmailRelevanceFilter;
use App\Domains\Integrations\Contracts\IntegrationConnectorContract;
use App\Domains\Integrations\DTOs\OAuthTokenPayload;
use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Services\ConnectorRegistry;
use App\Domains\Integrations\Services\IntegrationService;
use App\Domains\Transactions\Enums\CategoryType;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Enums\TransactionDirection;
use App\Domains\Transactions\Enums\TransactionSourceType;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Models\Category;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;
use App\Support\Security\EncryptedCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('K-01: GmailMessageFetcher queries only provider domains and EmailRelevanceFilter rejects spoofed domains, keywords, and pdf attachments', function (): void {
    Http::fake([
        'https://gmail.googleapis.com/gmail/v1/users/me/messages*' => Http::response(['messages' => []], 200),
    ]);

    $user = User::factory()->create();
    $account = ConnectedAccount::query()->create([
        'user_id' => $user->id,
        'provider' => IntegrationProvider::Gmail,
        'provider_account_id' => 'gmail-k01',
        'display_name' => 'Owner',
        'email_address' => 'owner@example.com',
        'access_token_encrypted' => EncryptedCredential::fromPlaintext('access-1')->ciphertext(),
        'status' => ConnectionStatus::Active,
    ]);

    app(GmailMessageFetcher::class)->fetchMessages($account, 'access-1', null, 10);

    Http::assertSent(function ($request): bool {
        $q = (string) ($request->data()['q'] ?? '');

        return str_contains($q, 'from:bca.co.id') && str_contains($q, 'newer_than:90d');
    });

    $filter = app(EmailRelevanceFilter::class);

    $validExact = new FetchedEmailMessage('1', null, 'Bank BCA <noreply@bca.co.id>', 'Info', null, 'mutasi', []);
    $validSubdomain = new FetchedEmailMessage('2', null, 'notif@mail.bca.co.id', 'Info', null, 'mutasi', []);
    $spoofedDomain = new FetchedEmailMessage('3', null, 'evil@bca.co.id.evil.com', 'Invoice', null, 'order', []);
    $unknownKeyword = new FetchedEmailMessage('4', null, 'promo@random-shop.com', 'Your order invoice', null, 'credit', []);
    $unknownPdf = new FetchedEmailMessage('5', null, 'stranger@unknown.org', 'Hello', null, 'see attached', [
        ['filename' => 'statement.pdf', 'mime_type' => 'application/pdf', 'size' => 1024, 'external_attachment_id' => 'att-1'],
    ]);

    expect($filter->isRelevant($validExact))->toBeTrue()
        ->and($filter->isRelevant($validSubdomain))->toBeTrue()
        ->and($filter->isRelevant($spoofedDomain))->toBeFalse()
        ->and($filter->isRelevant($unknownKeyword))->toBeFalse()
        ->and($filter->isRelevant($unknownPdf))->toBeFalse();
});

test('K-05: re-auth preserves refresh_token when null, replaces it when new, and disconnect revokes refresh_token', function (): void {
    $user = User::factory()->create();
    $revokedTokens = [];

    Http::fake([
        'https://oauth2.googleapis.com/revoke*' => Http::response([], 200),
    ]);

    $service = app(IntegrationService::class);

    $account = $service->connectFromOAuth($user, IntegrationProvider::Gmail, new OAuthTokenPayload(
        providerAccountId: 'google-123',
        emailAddress: 'owner@example.com',
        displayName: 'Owner',
        accessToken: 'access-1',
        refreshToken: 'refresh-1',
        expiresAt: null,
        scopes: ['https://www.googleapis.com/auth/gmail.readonly'],
    ));

    // Re-auth with null refreshToken must preserve refresh-1
    $account = $service->connectFromOAuth($user, IntegrationProvider::Gmail, new OAuthTokenPayload(
        providerAccountId: 'google-123',
        emailAddress: 'owner@example.com',
        displayName: 'Owner',
        accessToken: 'access-2',
        refreshToken: null,
        expiresAt: null,
        scopes: ['https://www.googleapis.com/auth/gmail.readonly'],
    ));

    expect(EncryptedCredential::fromCiphertext($account->refresh_token_encrypted)->reveal())->toBe('refresh-1');

    // Re-auth with new refreshToken must replace refresh-1 with refresh-2
    $account = $service->connectFromOAuth($user, IntegrationProvider::Gmail, new OAuthTokenPayload(
        providerAccountId: 'google-123',
        emailAddress: 'owner@example.com',
        displayName: 'Owner',
        accessToken: 'access-3',
        refreshToken: 'refresh-2',
        expiresAt: null,
        scopes: ['https://www.googleapis.com/auth/gmail.readonly'],
    ));

    expect(EncryptedCredential::fromCiphertext($account->refresh_token_encrypted)->reveal())->toBe('refresh-2');

    // Disconnect must revoke refresh-2 (not just access-3)
    $service->disconnect($user, $account);

    Http::assertSent(function ($request): bool {
        return str_contains($request->url(), 'oauth2.googleapis.com/revoke')
            && ($request->data()['token'] ?? null) === 'refresh-2';
    });

    expect($account->fresh()->refresh_token_encrypted)->toBeNull()
        ->and($account->fresh()->access_token_encrypted)->toBeNull()
        ->and($account->fresh()->status)->toBe(ConnectionStatus::Disconnected);
});

test('K-02: sensitive columns are encrypted at rest, readable during plaintext transition, and legacy command is idempotent', function (): void {
    $user = User::factory()->create();
    $account = ConnectedAccount::query()->create([
        'user_id' => $user->id,
        'provider' => IntegrationProvider::Gmail,
        'provider_account_id' => 'gmail-k02',
        'display_name' => 'Owner',
        'email_address' => 'owner@example.com',
        'status' => ConnectionStatus::Active,
    ]);

    $message = SourceMessage::query()->create([
        'user_id' => $user->id,
        'connected_account_id' => $account->id,
        'external_message_id' => 'msg-k02',
        'payload_hash' => hash('sha256', 'msg-k02'),
        'sender' => 'noreply@bca.co.id',
        'subject' => 'Secret Subject 123',
        'snippet' => 'Secret Snippet 456',
        'processing_status' => SourceMessageStatus::cases()[0],
    ]);

    $document = Document::query()->create([
        'user_id' => $user->id,
        'source_message_id' => $message->id,
        'disk' => 'local',
        'storage_path' => 'docs/test.pdf',
        'original_filename' => 'test.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'checksum_sha256' => hash('sha256', 'test'),
        'document_type' => DocumentType::Receipt,
        'status' => DocumentStatus::Extracted,
        'extracted_text' => 'Secret OCR Text 789',
    ]);

    $result = ExtractionResult::query()->create([
        'user_id' => $user->id,
        'document_id' => $document->id,
        'provider' => 'gemini',
        'model' => 'gemini-2.5-flash',
        'extracted_json' => ['merchant' => 'Kopi Kenangan'],
        'validation_status' => ExtractionValidationStatus::Valid,
    ]);

    $item = ExtractionItem::query()->create([
        'user_id' => $user->id,
        'extraction_result_id' => $result->id,
        'merchant_name' => 'Kopi Kenangan',
        'amount' => '25000.00',
        'currency' => 'IDR',
        'transaction_type' => 'expense',
        'raw_item_json' => ['secret_note' => 'latte'],
    ]);

    $rawMessage = DB::table('source_messages')->where('id', $message->id)->first();
    $rawDocument = DB::table('documents')->where('id', $document->id)->first();
    $rawResult = DB::table('extraction_results')->where('id', $result->id)->first();
    $rawItem = DB::table('extraction_items')->where('id', $item->id)->first();

    expect($rawMessage->subject)->not->toBe('Secret Subject 123')
        ->and($rawMessage->snippet)->not->toBe('Secret Snippet 456')
        ->and($rawDocument->extracted_text)->not->toBe('Secret OCR Text 789')
        ->and($rawResult->extracted_json)->not->toContain('Kopi Kenangan')
        ->and($rawItem->raw_item_json)->not->toContain('latte');

    // Legacy plaintext rows remain readable without error
    $legacyMsgId = DB::table('source_messages')->insertGetId([
        'connected_account_id' => $account->id,
        'external_message_id' => 'msg-legacy',
        'payload_hash' => hash('sha256', 'msg-legacy'),
        'subject' => 'Legacy Plaintext Subject',
        'snippet' => 'Legacy Plaintext Snippet',
        'processing_status' => SourceMessageStatus::cases()[0]->value,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(SourceMessage::query()->findOrFail($legacyMsgId)->subject)->toBe('Legacy Plaintext Subject');

    $this->artisan('app:encrypt-legacy-sensitive-columns --dry-run')->assertSuccessful();
    expect(DB::table('source_messages')->where('id', $legacyMsgId)->value('subject'))->toBe('Legacy Plaintext Subject');

    $this->artisan('app:encrypt-legacy-sensitive-columns')->assertSuccessful();
    expect(DB::table('source_messages')->where('id', $legacyMsgId)->value('subject'))->not->toBe('Legacy Plaintext Subject')
        ->and(SourceMessage::query()->findOrFail($legacyMsgId)->subject)->toBe('Legacy Plaintext Subject');
});

test('K-04: hard deleting a user cascades across all domain tables without touching other users', function (): void {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    foreach ([$userA, $userB] as $u) {
        $account = ConnectedAccount::query()->create([
            'user_id' => $u->id,
            'provider' => IntegrationProvider::Gmail,
            'provider_account_id' => 'acc-'.$u->id,
            'display_name' => 'Owner '.$u->id,
            'email_address' => $u->email,
            'status' => ConnectionStatus::Active,
        ]);

        $msg = SourceMessage::query()->create([
            'user_id' => $u->id,
            'connected_account_id' => $account->id,
            'external_message_id' => 'msg-'.$u->id,
            'payload_hash' => hash('sha256', 'msg-'.$u->id),
            'processing_status' => SourceMessageStatus::cases()[0],
        ]);

        $doc = Document::query()->create([
            'user_id' => $u->id,
            'source_message_id' => $msg->id,
            'disk' => 'local',
            'storage_path' => 'docs/'.$u->id.'.pdf',
            'original_filename' => 'file.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 10,
            'checksum_sha256' => hash('sha256', (string) $u->id),
            'document_type' => DocumentType::Receipt,
            'status' => DocumentStatus::Extracted,
        ]);

        $ext = ExtractionResult::query()->create([
            'user_id' => $u->id,
            'document_id' => $doc->id,
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
            'validation_status' => ExtractionValidationStatus::Valid,
        ]);

        ExtractionItem::query()->create([
            'user_id' => $u->id,
            'extraction_result_id' => $ext->id,
            'amount' => '10000.00',
            'currency' => 'IDR',
            'transaction_type' => 'expense',
        ]);

        $coa = ChartOfAccount::query()->create([
            'user_id' => $u->id,
            'code' => '1000-'.$u->id,
            'name' => 'Cash',
            'account_type' => AccountType::Asset,
            'normal_balance' => 'debit',
        ]);

        $period = AccountingPeriod::query()->create([
            'user_id' => $u->id,
            'name' => '2026-12',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);

        $cat = Category::query()->create([
            'user_id' => $u->id,
            'name' => 'Food',
            'slug' => 'food-'.$u->id,
            'category_type' => CategoryType::Expense,
        ]);

        $finAcc = FinancialAccount::query()->create([
            'user_id' => $u->id,
            'chart_of_account_id' => $coa->id,
            'name' => 'BCA',
            'account_type' => FinancialAccountType::Bank,
            'currency' => 'IDR',
        ]);

        $tx = Transaction::query()->create([
            'user_id' => $u->id,
            'financial_account_id' => $finAcc->id,
            'category_id' => $cat->id,
            'transaction_type' => 'expense',
            'status' => TransactionStatus::Posted,
            'source_type' => 'manual',
            'transaction_date' => '2026-12-15',
            'amount' => '10000.00',
            'currency' => 'IDR',
            'description' => 'Lunch',
        ]);

        $je = JournalEntry::query()->create([
            'user_id' => $u->id,
            'accounting_period_id' => $period->id,
            'transaction_id' => $tx->id,
            'entry_number' => 'JE-'.$u->id,
            'idempotency_key' => 'je-'.$u->id,
            'entry_date' => '2026-12-15',
            'description' => 'Lunch',
            'status' => 'draft',
        ]);

        JournalLine::query()->create([
            'journal_entry_id' => $je->id,
            'chart_of_account_id' => $coa->id,
            'line_number' => 1,
            'debit' => '10000.00',
            'credit' => '0.00',
        ]);
    }

    $userA->delete();

    $tablesWithUserId = DB::table('information_schema.COLUMNS')
        ->where('TABLE_SCHEMA', DB::getDatabaseName())
        ->where('COLUMN_NAME', 'user_id')
        ->pluck('TABLE_NAME');

    expect($tablesWithUserId)->not->toBeEmpty();

    foreach ($tablesWithUserId as $table) {
        expect(DB::table($table)->where('user_id', $userA->id)->count())
            ->toBe(0, "Expected 0 rows for deleted user in {$table}");
    }

    expect(DB::table('users')->where('id', $userA->id)->count())->toBe(0)
        ->and(DB::table('users')->where('id', $userB->id)->count())->toBe(1)
        ->and(DB::table('transactions')->where('user_id', $userB->id)->count())->toBe(1)
        ->and(DB::table('journal_entries')->where('user_id', $userB->id)->count())->toBe(1);
});

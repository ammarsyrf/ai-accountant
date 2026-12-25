<?php

declare(strict_types=1);

use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Enums\SyncRunStatus;
use App\Domains\Integrations\Jobs\SyncConnectedAccountJob;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Models\SyncRun;
use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Domains\Transactions\Services\TransactionPostingService;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;
use App\Support\Security\EncryptedCredential;
use Illuminate\Support\Facades\Http;

/**
 * The product's core promise: a financial email becomes a transaction that is
 * counted on the dashboard, with no manual user action.
 */
it('turns a synced bank email into a counted dashboard expense with no manual step', function (): void {
    $owner = User::factory()->create();

    $account = ConnectedAccount::query()->create([
        'user_id' => $owner->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Personal Gmail',
        'email_address' => 'me@gmail.com',
        'provider_account_id' => 'sub-1',
        'access_token_encrypted' => EncryptedCredential::fromPlaintext('token')->ciphertext(),
        'token_expires_at' => now()->utc()->addHour(),
        'status' => ConnectionStatus::Active,
    ]);

    $body = "Transaksi Kartu Kredit -3079\nGOJEK - IDR 68,500.00\ntanggal 16/09/26";

    Http::fake([
        'https://gmail.googleapis.com/gmail/v1/users/me/messages?maxResults=50*' => Http::response([
            'messages' => [['id' => 'msg-1']],
        ], 200),
        'https://gmail.googleapis.com/gmail/v1/users/me/messages/msg-1*' => Http::response([
            'id' => 'msg-1',
            'internalDate' => '1765000000000',
            'snippet' => 'GOJEK - IDR 68,500.00',
            'payload' => [
                'headers' => [
                    ['name' => 'From', 'value' => 'notifikasi@ocbc.id'],
                    ['name' => 'Subject', 'value' => 'Notifikasi Transaksi Kartu Kredit'],
                ],
                'parts' => [[
                    'mimeType' => 'text/plain',
                    'body' => ['data' => rtrim(strtr(base64_encode($body), '+/', '-_'), '=')],
                ]],
            ],
        ], 200),
    ]);

    SyncConnectedAccountJob::dispatchSync(
        SyncRun::query()->create([
            'connected_account_id' => $account->id,
            'status' => SyncRunStatus::Queued,
        ])->id,
    );

    $txn = Transaction::query()
        ->where('user_id', $owner->id)
        ->first();

    expect($txn)->not->toBeNull()
        ->and($txn->amount)->toBe('68500.00')
        ->and($txn->transaction_type)->toBe(TransactionType::Expense)
        ->and($txn->merchant?->name)->toBe('GOJEK')
        ->and($txn->status)->not->toBe(TransactionStatus::Candidate)
        ->and($txn->status)->toBe(TransactionStatus::Confirmed);

    // The email is traceable back to the transaction.
    expect($txn->sources)->not->toBeEmpty();
    expect(SourceMessage::query()->where('external_message_id', 'msg-1')->exists())->toBeTrue();

    // And it is counted on the dashboard without any manual posting.
    $this->actingAs($owner)
        ->get('/?period=all')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Foundation/Status')
            ->where('expenses.total_expenses', '68500.00')
        );

    $this->actingAs($owner)->get('/reports?from_date=2026-09-01&to_date=2026-09-30')
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('transactionSummary.expenses', '68500.00')
        ->where('transactionSummary.unposted_count', 1)
        ->where('report.income_statement.total_expenses', '0.00'));
});

it('counts confirmed and posted transactions but ignores candidates and excluded rows', function (): void {
    $owner = User::factory()->create();
    $accounts = app(FinancialAccountService::class);
    $txns = app(TransactionService::class);

    $bank = $accounts->create($owner, [
        'name' => 'BCA',
        'account_type' => FinancialAccountType::Bank,
    ]);

    $txns->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => now()->utc()->toDateString(),
        'description' => 'Confirmed lunch',
        'amount' => '50000.00',
        'financial_account_id' => $bank->id,
        'status' => TransactionStatus::Confirmed,
    ]);

    $txns->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => now()->utc()->toDateString(),
        'description' => 'Candidate lunch',
        'amount' => '999999.00',
        'financial_account_id' => $bank->id,
        'status' => TransactionStatus::Candidate,
    ]);

    $posted = $txns->createManual($owner, [
        'transaction_type' => TransactionType::Expense,
        'transaction_date' => now()->utc()->toDateString(),
        'description' => 'Posted lunch',
        'amount' => '25000.00',
        'financial_account_id' => $bank->id,
        'auto_post' => true,
    ]);

    app(TransactionPostingService::class)->post($owner, $posted);

    $this->actingAs($owner)
        ->get('/?period=all')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Foundation/Status')
            ->where('expenses.total_expenses', '75000.00')
        );

    expect(
        Transaction::query()->forOwner($owner)->counted()->count(),
    )->toBe(2);
});

it('saves an email transfer when only the source financial account is matched', function (): void {
    $owner = User::factory()->create();
    $accounts = app(FinancialAccountService::class);
    $txns = app(TransactionService::class);

    $bca = $accounts->create($owner, [
        'name' => 'BCA',
        'account_type' => FinancialAccountType::Bank,
    ]);

    $txn = $txns->createManual($owner, [
        'transaction_type' => TransactionType::Transfer,
        'transaction_date' => '2026-12-25',
        'description' => 'Pindah ke Poket Jajan',
        'amount' => '13785.00',
        'financial_account_id' => $bca->id,
        'external_reference' => '9527120261225135257736TPK0022280341',
        'status' => TransactionStatus::Confirmed,
        'auto_post' => false,
        'source_type' => 'email_message',
    ]);

    expect($txn->transaction_type)->toBe(TransactionType::Transfer)
        ->and($txn->financial_account_id)->toBe($bca->id)
        ->and($txn->destination_financial_account_id)->toBeNull()
        ->and($txn->amount)->toBe('13785.00');
});

<?php

declare(strict_types=1);

use App\Domains\Accounting\DTOs\JournalLineData;
use App\Domains\Accounting\DTOs\PostJournalData;
use App\Domains\Accounting\Enums\JournalStatus;
use App\Domains\Accounting\Exceptions\LedgerException;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Accounting\Models\JournalLine;
use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Accounting\Services\LedgerPostingService;
use App\Domains\Identity\Models\AuditLog;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Carbon\CarbonImmutable;

it('posts balanced double-entry journals atomically, assigns sequential entry numbers, and logs audit event', function (): void {
    $owner = User::factory()->create();
    app(AccountingBootstrapper::class)->bootstrapOwner($owner);

    $cash = ChartOfAccount::query()->forOwner($owner)->where('code', '1110')->firstOrFail();
    $equity = ChartOfAccount::query()->forOwner($owner)->where('code', '3100')->firstOrFail();

    $response = $this->actingAs($owner)->postJson('/api/v1/accounting/journals', [
        'entry_date' => '2026-12-07',
        'description' => 'Opening cash balance',
        'idempotency_key' => 'm2-post-001',
        'lines' => [
            ['chart_of_account_id' => $cash->id, 'debit' => '5000000.00', 'credit' => '0.00'],
            ['chart_of_account_id' => $equity->id, 'debit' => '0.00', 'credit' => '5000000.00'],
        ],
    ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.journal.entry_number', 'JE-2026-000001')
        ->assertJsonPath('data.journal.status', 'posted')
        ->assertJsonPath('data.journal.total_debit', '5000000.00')
        ->assertJsonPath('data.journal.total_credit', '5000000.00');

    expect(AuditLog::query()->where('user_id', $owner->id)->where('action', 'journal.posted')->count())->toBe(1);
});

it('is idempotent when posting with the same idempotency_key', function (): void {
    $owner = User::factory()->create();
    app(AccountingBootstrapper::class)->bootstrapOwner($owner);

    $bank = ChartOfAccount::query()->forOwner($owner)->where('code', '1120')->firstOrFail();
    $food = ChartOfAccount::query()->forOwner($owner)->where('code', '5100')->firstOrFail();

    $payload = [
        'entry_date' => '2026-12-07',
        'description' => 'Grocery purchase',
        'idempotency_key' => 'same-key-123',
        'lines' => [
            ['chart_of_account_id' => $food->id, 'debit' => '125000.00', 'credit' => '0.00'],
            ['chart_of_account_id' => $bank->id, 'debit' => '0.00', 'credit' => '125000.00'],
        ],
    ];

    $first = $this->actingAs($owner)->postJson('/api/v1/accounting/journals', $payload)->assertCreated();
    $second = $this->actingAs($owner)->postJson('/api/v1/accounting/journals', $payload)->assertCreated();

    expect($second->json('data.journal.id'))->toBe($first->json('data.journal.id'))
        ->and(JournalEntry::query()->forOwner($owner)->count())->toBe(1)
        ->and(JournalLine::query()->count())->toBe(2);
});

it('rejects unbalanced, single-line, dual-sided, zero, negative, and inactive account journals', function (): void {
    $owner = User::factory()->create();
    app(AccountingBootstrapper::class)->bootstrapOwner($owner);

    $bank = ChartOfAccount::query()->forOwner($owner)->where('code', '1120')->firstOrFail();
    $food = ChartOfAccount::query()->forOwner($owner)->where('code', '5100')->firstOrFail();
    $inactive = ChartOfAccount::query()->create([
        'user_id' => $owner->id,
        'code' => '5999',
        'name' => 'Inactive Expense',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'is_active' => false,
    ]);

    $service = app(LedgerPostingService::class);
    $date = CarbonImmutable::parse('2026-12-07', 'UTC');

    // Unbalanced by 0.01
    expect(fn () => $service->post($owner, new PostJournalData(
        entryDate: $date,
        description: 'Unbalanced',
        idempotencyKey: 'bad-1',
        lines: [
            new JournalLineData($food->id, MoneyDecimal::of('100000.00'), MoneyDecimal::zero()),
            new JournalLineData($bank->id, MoneyDecimal::zero(), MoneyDecimal::of('99999.99')),
        ],
    )))->toThrow(LedgerException::class);

    // Fewer than 2 lines
    expect(fn () => $service->post($owner, new PostJournalData(
        entryDate: $date,
        description: 'Single line',
        idempotencyKey: 'bad-2',
        lines: [
            new JournalLineData($food->id, MoneyDecimal::of('1000.00'), MoneyDecimal::zero()),
        ],
    )))->toThrow(LedgerException::class);

    // Both debit and credit > 0 on one line
    expect(fn () => $service->post($owner, new PostJournalData(
        entryDate: $date,
        description: 'Dual sided line',
        idempotencyKey: 'bad-3',
        lines: [
            new JournalLineData($food->id, MoneyDecimal::of('1000.00'), MoneyDecimal::of('1000.00')),
            new JournalLineData($bank->id, MoneyDecimal::zero(), MoneyDecimal::zero()),
        ],
    )))->toThrow(LedgerException::class);

    // Negative amount
    expect(fn () => $service->post($owner, new PostJournalData(
        entryDate: $date,
        description: 'Negative',
        idempotencyKey: 'bad-4',
        lines: [
            new JournalLineData($food->id, MoneyDecimal::of('-100.00'), MoneyDecimal::zero()),
            new JournalLineData($bank->id, MoneyDecimal::zero(), MoneyDecimal::of('-100.00')),
        ],
    )))->toThrow(LedgerException::class);

    // Inactive account
    expect(fn () => $service->post($owner, new PostJournalData(
        entryDate: $date,
        description: 'Inactive account',
        idempotencyKey: 'bad-5',
        lines: [
            new JournalLineData($inactive->id, MoneyDecimal::of('5000.00'), MoneyDecimal::zero()),
            new JournalLineData($bank->id, MoneyDecimal::zero(), MoneyDecimal::of('5000.00')),
        ],
    )))->toThrow(LedgerException::class);

    expect(JournalEntry::query()->count())->toBe(0)
        ->and(JournalLine::query()->count())->toBe(0);
});

it('enforces immutability on posted journal entries and their lines', function (): void {
    $owner = User::factory()->create();
    app(AccountingBootstrapper::class)->bootstrapOwner($owner);

    $bank = ChartOfAccount::query()->forOwner($owner)->where('code', '1120')->firstOrFail();
    $food = ChartOfAccount::query()->forOwner($owner)->where('code', '5100')->firstOrFail();

    $entry = app(LedgerPostingService::class)->post($owner, new PostJournalData(
        entryDate: CarbonImmutable::parse('2026-12-07', 'UTC'),
        description: 'Immutable test entry',
        idempotencyKey: 'immutable-1',
        lines: [
            new JournalLineData($food->id, MoneyDecimal::of('75000.00'), MoneyDecimal::zero()),
            new JournalLineData($bank->id, MoneyDecimal::zero(), MoneyDecimal::of('75000.00')),
        ],
    ));

    expect($entry->status)->toBe(JournalStatus::Posted)
        ->and(fn () => $entry->update(['description' => 'Tampered']))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class);

    $firstLine = $entry->lines->firstOrFail();

    expect(fn () => $firstLine->update(['debit' => '999999.00']))->toThrow(LogicException::class)
        ->and(fn () => $firstLine->delete())->toThrow(LogicException::class)
        ->and(fn () => JournalLine::query()->create([
            'journal_entry_id' => $entry->id,
            'chart_of_account_id' => $bank->id,
            'line_number' => 3,
            'debit' => '100.00',
            'credit' => '0.00',
        ]))->toThrow(LogicException::class);

    expect($entry->fresh()->description)->toBe('Immutable test entry')
        ->and($firstLine->fresh()->debit)->toBe('75000.00');
});

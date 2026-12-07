<?php

declare(strict_types=1);

use App\Domains\Accounting\DTOs\JournalLineData;
use App\Domains\Accounting\DTOs\PostJournalData;
use App\Domains\Accounting\Enums\JournalStatus;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Accounting\Services\LedgerPostingService;
use App\Domains\Identity\Models\AuditLog;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Carbon\CarbonImmutable;

it('reverses a posted journal entry with swapped debits/credits and prevents double reversal', function (): void {
    $owner = User::factory()->create();
    app(AccountingBootstrapper::class)->bootstrapOwner($owner);

    $bank = ChartOfAccount::query()->forOwner($owner)->where('code', '1120')->firstOrFail();
    $salary = ChartOfAccount::query()->forOwner($owner)->where('code', '4100')->firstOrFail();

    $original = app(LedgerPostingService::class)->post($owner, new PostJournalData(
        entryDate: CarbonImmutable::parse('2026-12-07', 'UTC'),
        description: 'Salary deposit',
        idempotencyKey: 'orig-salary-1',
        lines: [
            new JournalLineData($bank->id, MoneyDecimal::of('10000000.00'), MoneyDecimal::zero()),
            new JournalLineData($salary->id, MoneyDecimal::zero(), MoneyDecimal::of('10000000.00')),
        ],
    ));

    $response = $this->actingAs($owner)->postJson("/api/v1/accounting/journals/{$original->id}/reverse", [
        'reason' => 'Duplicate posting correction',
    ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.journal.status', 'posted')
        ->assertJsonPath('data.journal.reversal_of_id', $original->id)
        ->assertJsonPath('data.journal.total_debit', '10000000.00')
        ->assertJsonPath('data.journal.total_credit', '10000000.00');

    $lines = $response->json('data.journal.lines');
    expect($lines[0]['chart_of_account_id'])->toBe($bank->id)
        ->and($lines[0]['debit'])->toBe('0.00')
        ->and($lines[0]['credit'])->toBe('10000000.00')
        ->and($lines[1]['chart_of_account_id'])->toBe($salary->id)
        ->and($lines[1]['debit'])->toBe('10000000.00')
        ->and($lines[1]['credit'])->toBe('0.00');

    expect($original->fresh()->status)->toBe(JournalStatus::Reversed)
        ->and(AuditLog::query()->where('user_id', $owner->id)->where('action', 'journal.reversed')->count())->toBe(1);

    // Second reversal attempt with a different idempotency key is rejected
    $this->actingAs($owner)->postJson("/api/v1/accounting/journals/{$original->id}/reverse", [
        'reason' => 'Second reversal attempt',
        'idempotency_key' => 'second-attempt',
    ])->assertStatus(422);
});

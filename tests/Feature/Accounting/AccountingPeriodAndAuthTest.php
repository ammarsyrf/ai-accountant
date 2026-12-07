<?php

declare(strict_types=1);

use App\Domains\Accounting\DTOs\JournalLineData;
use App\Domains\Accounting\DTOs\PostJournalData;
use App\Domains\Accounting\Models\AccountingPeriod;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Accounting\Services\AccountingBootstrapper;
use App\Domains\Accounting\Services\LedgerPostingService;
use App\Domains\Identity\Models\AuditLog;
use App\Models\User;
use App\Support\Money\MoneyDecimal;
use Carbon\CarbonImmutable;

it('bootstraps default chart of accounts idempotently and enforces closed/reopened periods', function (): void {
    $owner = User::factory()->create();
    $bootstrapper = app(AccountingBootstrapper::class);
    $bootstrapper->bootstrapOwner($owner);
    $firstCount = ChartOfAccount::query()->forOwner($owner)->count();

    $bootstrapper->bootstrapOwner($owner);
    expect(ChartOfAccount::query()->forOwner($owner)->count())->toBe($firstCount);

    $bank = ChartOfAccount::query()->forOwner($owner)->where('code', '1120')->firstOrFail();
    $food = ChartOfAccount::query()->forOwner($owner)->where('code', '5100')->firstOrFail();

    $period = AccountingPeriod::query()->forOwner($owner)->firstOrFail();
    $entryDate = $period->start_date->toDateString();

    $this->actingAs($owner)
        ->postJson("/api/v1/accounting/periods/{$period->id}/close")
        ->assertOk()
        ->assertJsonPath('data.period.status', 'closed');

    // Posting into closed period fails with 422
    $this->actingAs($owner)
        ->postJson('/api/v1/accounting/journals', [
            'entry_date' => $entryDate,
            'description' => 'Closed period attempt',
            'lines' => [
                ['chart_of_account_id' => $food->id, 'debit' => '25000.00', 'credit' => '0.00'],
                ['chart_of_account_id' => $bank->id, 'debit' => '0.00', 'credit' => '25000.00'],
            ],
        ])
        ->assertStatus(422);

    // Reopen with reason and post
    $this->actingAs($owner)
        ->postJson("/api/v1/accounting/periods/{$period->id}/reopen", [
            'reason' => 'Late bank fee adjustment',
        ])
        ->assertOk()
        ->assertJsonPath('data.period.status', 'open');

    expect(AuditLog::query()->where('user_id', $owner->id)->where('action', 'accounting_period.reopened')->count())->toBe(1);

    $this->actingAs($owner)
        ->postJson('/api/v1/accounting/journals', [
            'entry_date' => $entryDate,
            'description' => 'Reopened period entry',
            'lines' => [
                ['chart_of_account_id' => $food->id, 'debit' => '25000.00', 'credit' => '0.00'],
                ['chart_of_account_id' => $bank->id, 'debit' => '0.00', 'credit' => '25000.00'],
            ],
        ])
        ->assertCreated();
});

it('blocks cross-owner access to journals, periods, and chart of accounts', function (): void {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    $bootstrapper = app(AccountingBootstrapper::class);
    $bootstrapper->bootstrapOwner($userA);
    $bootstrapper->bootstrapOwner($userB);

    $bankA = ChartOfAccount::query()->forOwner($userA)->where('code', '1120')->firstOrFail();
    $foodA = ChartOfAccount::query()->forOwner($userA)->where('code', '5100')->firstOrFail();
    $bankB = ChartOfAccount::query()->forOwner($userB)->where('code', '1120')->firstOrFail();

    $entryB = app(LedgerPostingService::class)->post($userB, new PostJournalData(
        entryDate: CarbonImmutable::parse('2026-12-07', 'UTC'),
        description: 'Owner B entry',
        idempotencyKey: 'user-b-1',
        lines: [
            new JournalLineData($bankB->id, MoneyDecimal::of('10000.00'), MoneyDecimal::zero()),
            new JournalLineData(ChartOfAccount::query()->forOwner($userB)->where('code', '4100')->firstOrFail()->id, MoneyDecimal::zero(), MoneyDecimal::of('10000.00')),
        ],
    ));

    $periodB = AccountingPeriod::query()->forOwner($userB)->firstOrFail();

    // User A cannot view or reverse User B's journal
    $this->actingAs($userA)->getJson("/api/v1/accounting/journals/{$entryB->id}")->assertForbidden();
    $this->actingAs($userA)->postJson("/api/v1/accounting/journals/{$entryB->id}/reverse", ['reason' => 'IDOR'])->assertForbidden();

    // User A cannot close User B's period
    $this->actingAs($userA)->postJson("/api/v1/accounting/periods/{$periodB->id}/close")->assertForbidden();

    // User A cannot post using User B's chart_of_account_id
    $this->actingAs($userA)->postJson('/api/v1/accounting/journals', [
        'entry_date' => '2026-12-07',
        'description' => 'Cross-owner CoA injection',
        'lines' => [
            ['chart_of_account_id' => $foodA->id, 'debit' => '10000.00', 'credit' => '0.00'],
            ['chart_of_account_id' => $bankB->id, 'debit' => '0.00', 'credit' => '10000.00'],
        ],
    ])->assertStatus(422);

    expect(JournalEntry::query()->forOwner($userA)->count())->toBe(0);
    expect($bankA->isOwnedBy($userA))->toBeTrue();
});

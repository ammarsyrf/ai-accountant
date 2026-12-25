<?php

declare(strict_types=1);

use App\Domains\Ingestion\Services\EmailCategoryResolver;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Category;
use App\Models\User;

it('maps merchants to owner categories and never leaves an email expense uncategorised', function (): void {
    $owner = User::factory()->create();
    app(\App\Domains\Transactions\Services\TransactionBootstrapper::class)->bootstrapOwner($owner);
    $resolver = app(EmailCategoryResolver::class);
    $id = fn (string $name) => Category::query()->forOwner($owner)->where('name', $name)->value('id');

    expect($resolver->resolve($owner, TransactionType::Expense, 'INDOMARET'))->toBe($id('Food & Groceries'))
        ->and($resolver->resolve($owner, TransactionType::Expense, 'Spbu 34.164.08'))->toBe($id('Transport'))
        ->and($resolver->resolve($owner, TransactionType::Expense, 'Random Toko'))->toBe($id('Shopping'))
        ->and($resolver->resolve($owner, TransactionType::Expense, 'CV Sinar Abadi'))->toBe($id('General Expenses'))
        ->and($resolver->resolve($owner, TransactionType::Income, 'INDOMARET'))->toBe($id('Other Income'))
        ->and($resolver->resolve($owner, TransactionType::Transfer, 'Poket'))->toBe($id('Pindah Poket'))
        ->and($resolver->resolve($owner, TransactionType::Transfer, 'Rekening Tabungan'))->toBe($id('Transfer Internal'));
});

it('categorizes Indonesian merchants and resolves rule-priority ambiguities accurately', function (): void {
    $owner = User::factory()->create();
    app(\App\Domains\Transactions\Services\TransactionBootstrapper::class)->bootstrapOwner($owner);
    $resolver = app(EmailCategoryResolver::class);
    $nameFor = fn (?int $catId): ?string => $catId !== null
        ? Category::query()->forOwner($owner)->whereKey($catId)->value('name')
        : null;

    expect($nameFor($resolver->resolve($owner, TransactionType::Expense, 'Toko Roti Holland Bakery')))->toBe('Food & Groceries')
        ->and($nameFor($resolver->resolve($owner, TransactionType::Expense, 'Tk Rahmat jl setia 1')))->toBe('Shopping')
        ->and($nameFor($resolver->resolve($owner, TransactionType::Expense, 'Bintang Cell')))->toBe('Shopping')
        ->and($nameFor($resolver->resolve($owner, TransactionType::Expense, 'Bioskop XXI')))->toBe('Entertainment')
        ->and($nameFor($resolver->resolve($owner, TransactionType::Expense, 'GoPay Top Up')))->toBe('Transfer & Top Up')
        ->and($nameFor($resolver->resolve($owner, TransactionType::Expense, 'Biaya Admin Bulanan')))->toBe('Fees & Bank Charges')
        ->and($nameFor($resolver->resolve($owner, TransactionType::Expense, 'Tagihan Listrik PLN')))->toBe('Housing & Utilities')
        ->and($nameFor($resolver->resolve($owner, TransactionType::Income, null, null, 'Tabungan Together')))->toBe('Kantong Bersama')
        ->and($nameFor($resolver->resolve($owner, TransactionType::Expense, 'Pembayaran Jasa Konsultasi')))->toBe('General Expenses');
});

it('auto-bootstraps and auto-creates COA accounts for email categories', function (): void {
    $owner = User::factory()->create();
    $resolver = app(EmailCategoryResolver::class);

    // First email for an owner with NO COA yet triggers bootstrap + links existing 5100 Food & Groceries.
    $foodCatId = $resolver->resolve($owner, TransactionType::Expense, 'INDOMARET');
    $foodCat = Category::query()->with('chartOfAccount')->find($foodCatId);

    expect($foodCat?->chartOfAccount)->not->toBeNull()
        ->and($foodCat?->chartOfAccount?->code)->toBe('5100');

    // New category from email auto-creates a non-system expense COA in 5600-5899 and reuses it.
    $entCatId = $resolver->resolve($owner, TransactionType::Expense, 'Bioskop XXI');
    $entCatIdAgain = $resolver->resolve($owner, TransactionType::Expense, 'CGV Cinema');
    $entCat = Category::query()->with('chartOfAccount')->find($entCatId);

    expect($entCatId)->toBe($entCatIdAgain)
        ->and($entCat?->chartOfAccount)->not->toBeNull()
        ->and($entCat?->chartOfAccount?->code)->toBe('5600')
        ->and($entCat?->chartOfAccount?->name)->toBe('Entertainment')
        ->and($entCat?->chartOfAccount?->is_system)->toBeFalse();

    // New income category from email auto-creates an income COA in 4400-4899.
    $sharedCatId = $resolver->resolve($owner, TransactionType::Income, null, null, 'Kantong Bersama');
    $sharedCat = Category::query()->with('chartOfAccount')->find($sharedCatId);

    expect($sharedCat?->chartOfAccount)->not->toBeNull()
        ->and($sharedCat?->chartOfAccount?->code)->toBe('4400')
        ->and($sharedCat?->chartOfAccount?->name)->toBe('Kantong Bersama');

    // Transfers stay without an expense COA.
    $transferCatId = $resolver->resolve($owner, TransactionType::Transfer, 'Poket Jajan');
    $transferCat = Category::query()->find($transferCatId);
    expect($transferCat?->chart_of_account_id)->toBeNull();
});

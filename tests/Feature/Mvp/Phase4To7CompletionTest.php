<?php

declare(strict_types=1);

use App\Domains\Ingestion\Parsers\AiPipelineLlmExtractor;
use App\Domains\Ingestion\Parsers\Contracts\LlmExtractor;
use App\Domains\Ingestion\Parsers\GojekReceiptParser;
use App\Domains\Ingestion\Parsers\NormalizedEmail;
use App\Domains\Ingestion\Parsers\OcbcCardAlertParser;
use App\Domains\Transactions\Enums\CategoryType;
use App\Domains\Transactions\Models\Category;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('Fase 4: OcbcCardAlertParser and GojekReceiptParser parse email fixtures accurately and LlmExtractor contract is bound', function (): void {
    $ocbcText = file_get_contents(base_path('tests/Fixtures/emails/ocbc-card-alert.txt'));
    $gojekText = file_get_contents(base_path('tests/Fixtures/emails/gojek-receipt.txt'));

    $ocbcEmail = new NormalizedEmail(
        from: 'OCBC <noreply@ocbc.id>',
        subject: 'Notifikasi Transaksi Kartu Kredit OCBC',
        text: (string) $ocbcText,
        receivedAt: CarbonImmutable::parse('2026-12-15 12:00:00', 'Asia/Jakarta'),
    );

    $gojekEmail = new NormalizedEmail(
        from: 'Gojek <no-reply@gojek.com>',
        subject: 'Your Gojek order receipt',
        text: (string) $gojekText,
        receivedAt: CarbonImmutable::parse('2026-12-15 13:00:00', 'Asia/Jakarta'),
    );

    $ocbcParser = new OcbcCardAlertParser();
    $gojekParser = new GojekReceiptParser();

    expect($ocbcParser->supports($ocbcEmail))->toBeTrue()
        ->and($gojekParser->supports($gojekEmail))->toBeTrue();

    $ocbcParsed = $ocbcParser->parse($ocbcEmail);
    $gojekParsed = $gojekParser->parse($gojekEmail);

    expect($ocbcParsed)->not->toBeNull()
        ->and($ocbcParsed->amount)->toBe('185000.00')
        ->and($ocbcParsed->last4)->toBe('4821')
        ->and($gojekParsed)->not->toBeNull()
        ->and($gojekParsed->amount)->toBe('68500.00')
        ->and($gojekParsed->merchant)->toContain('Bakmi GM');

    $extractor = app(AiPipelineLlmExtractor::class);
    expect($extractor)->toBeInstanceOf(LlmExtractor::class);
});

test('Fase 5-7: user_rules, recurring_bills, fx_rates, and weekly_recaps persist and cascade on user hard delete', function (): void {
    $user = User::factory()->create();
    $category = Category::query()->create([
        'user_id' => $user->id,
        'name' => 'Food & Dining',
        'slug' => 'food-dining-'.$user->id,
        'category_type' => CategoryType::Expense,
    ]);

    DB::table('user_rules')->insert([
        'user_id' => $user->id,
        'match_type' => 'merchant',
        'pattern' => 'kopi kenangan',
        'category_id' => $category->id,
        'priority' => 10,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('recurring_bills')->insert([
        'user_id' => $user->id,
        'merchant_name' => 'Netflix',
        'category_id' => $category->id,
        'average_amount' => '186000.00',
        'currency' => 'IDR',
        'interval_days' => 30,
        'next_due_date' => '2027-01-15',
        'status' => 'suggested',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('fx_rates')->insert([
        'base_currency' => 'USD',
        'quote_currency' => 'IDR',
        'rate' => '16000.000000',
        'rate_date' => '2026-12-15',
        'source' => 'manual',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('weekly_recaps')->insert([
        'user_id' => $user->id,
        'week_start' => '2026-12-08',
        'week_end' => '2026-12-14',
        'total_spent' => '500000.00',
        'vs_usual_delta' => '-50000.00',
        'top_merchant' => 'Bakmi GM',
        'transaction_count' => 5,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $user->delete();

    expect(DB::table('user_rules')->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('recurring_bills')->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('weekly_recaps')->where('user_id', $user->id)->count())->toBe(0);
});

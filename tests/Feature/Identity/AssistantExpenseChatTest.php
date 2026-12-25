<?php

declare(strict_types=1);

use App\Domains\Assistant\Models\AiConversation;
use App\Domains\Assistant\Services\ExpenseCommand;
use App\Domains\Transactions\Models\Transaction;
use App\Models\User;

it('lets a logged in web user record a simple expense from chat', function (): void {
    $user = User::factory()->create(['timezone' => 'Asia/Jakarta']);
    $response = $this->actingAs($user)->postJson('/assistant/chat', ['question' => 'beli kopi 8k']);
    $response->assertOk()->assertJsonPath('message.model', null);
    $transaction = Transaction::query()->where('user_id', $user->id)->sole();
    expect($transaction->description)->toBe('kopi')->and($transaction->amount)->toBe('8000.00')
        ->and($transaction->transaction_type->value)->toBe('expense')
        ->and($transaction->financial_account_id)->toBeNull()
        ->and($transaction->status->value)->toBe('confirmed');
    $response->assertJsonPath('message.content', fn ($content) => str_contains($content, '8.000'));
});

it('supports ribu and rejects ambiguous instructions instead of creating transactions', function (): void {
    $parser = app(ExpenseCommand::class);
    expect($parser->parse('beli kopi 8ribu')['amount'])->toBe('8000')
        ->and($parser->parse('beli kopi dan roti 8k'))->toBeNull()
        ->and($parser->parse('beli kopi kemarin 8k'))->toBeNull()
        ->and($parser->parse('beli kopi 0'))->toBeNull();
});

it('requires a web session and rejects another users conversation', function (): void {
    $this->postJson('/assistant/chat', ['question' => 'beli kopi 8k'])->assertUnauthorized();
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $conversation = AiConversation::create(['user_id' => $other->id, 'title' => 'Private']);
    $this->actingAs($owner)->postJson('/assistant/chat', ['conversation_id' => $conversation->id, 'question' => 'beli kopi 8k'])->assertNotFound();
    expect(Transaction::query()->where('user_id', $owner->id)->count())->toBe(0);
});

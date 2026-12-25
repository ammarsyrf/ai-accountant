<?php

declare(strict_types=1);

use App\Domains\AI\Providers\FallbackAiProvider;
use App\Domains\AI\Providers\GeminiProvider;
use App\Domains\AI\Providers\OpenAiCompatibleProvider;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

it('uses primary Gemini without calling fallback when Gemini succeeds', function (): void {
    Config::set('ai.gemini.api_key', 'test-gemini-key');
    Config::set('ai.gemini.model', 'gemini-2.5-flash');
    Config::set('ai.fallback.enabled', true);
    Config::set('ai.fallback.provider', 'openrouter');
    Config::set('ai.fallback.api_key', 'test-openrouter-key');
    Config::set('ai.fallback.base_url', 'https://openrouter.ai/api/v1');
    Config::set('ai.fallback.model', 'openai/gpt-4o-mini');

    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => ['parts' => [['text' => '{"transactions":[]}']]],
            ]],
            'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5, 'totalTokenCount' => 15],
        ], 200),
    ]);

    $provider = new FallbackAiProvider(new GeminiProvider, new OpenAiCompatibleProvider);
    $res = $provider->extractStructured('sample text');

    expect($res->provider)->toBe('gemini');
    Http::assertNotSent(fn ($req): bool => str_contains($req->url(), 'openrouter.ai'));
});

it('falls back to OpenRouter when Gemini returns 429 rate limit', function (): void {
    Config::set('ai.gemini.api_key', 'test-gemini-key');
    Config::set('ai.gemini.max_retries', 0);
    Config::set('ai.fallback.enabled', true);
    Config::set('ai.fallback.provider', 'openrouter');
    Config::set('ai.fallback.api_key', 'test-openrouter-key');
    Config::set('ai.fallback.base_url', 'https://openrouter.ai/api/v1');
    Config::set('ai.fallback.model', 'openai/gpt-4o-mini');

    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response(['error' => ['status' => 'RESOURCE_EXHAUSTED']], 429),
        'https://openrouter.ai/api/v1/chat/completions' => Http::response([
            'choices' => [[
                'message' => [
                    'content' => '{"transactions":[{"transaction_type":"expense","direction":"debit","merchant":"Alfamart","transaction_date":"2026-12-25","amount":"25000.00","currency":"IDR","description":"Belanja","payment_status":"paid","payment_method":null,"reference_number":null,"tax_amount":null,"fee_amount":null,"balance_after":null,"category":"Shopping","confidence":0.9}]}',
                ],
            ]],
            'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 15, 'total_tokens' => 35],
        ], 200),
    ]);

    $provider = new FallbackAiProvider(new GeminiProvider, new OpenAiCompatibleProvider);
    $res = $provider->extractStructured('Alfamart Rp 25.000');

    expect($res->provider)->toBe('openrouter');
    expect($res->model)->toBe('openai/gpt-4o-mini');
    expect($res->rawPayload['transactions'])->toHaveCount(1);
    expect($res->totalTokens)->toBe(35);
});

it('uses fallback when Gemini API key is empty and fallback is configured', function (): void {
    Config::set('ai.gemini.api_key', '');
    Config::set('ai.fallback.enabled', true);
    Config::set('ai.fallback.provider', '9router');
    Config::set('ai.fallback.api_key', 'test-9router-key');
    Config::set('ai.fallback.base_url', 'https://9router.example.com/v1');
    Config::set('ai.fallback.model', 'auto');

    Http::fake([
        'https://9router.example.com/v1/chat/completions' => Http::response([
            'choices' => [[
                'message' => ['content' => "```json\n{\"transactions\":[]}\n```"],
            ]],
            'usage' => ['total_tokens' => 12],
        ], 200),
    ]);

    $provider = new FallbackAiProvider(new GeminiProvider, new OpenAiCompatibleProvider);
    $res = $provider->extractStructured('no transaction email');

    expect($res->provider)->toBe('9router');
    expect($res->rawPayload)->toBe(['transactions' => []]);
});

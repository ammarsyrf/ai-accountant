<?php

declare(strict_types=1);

return [
    'enabled' => filter_var(env('AI_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'provider' => env('AI_PROVIDER', 'gemini'),
    'prompt_version' => 'v2',
    'schema_version' => '2.0',
    'redact_sensitive_inputs' => true,

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout_seconds' => (int) env('AI_TIMEOUT_SECONDS', 30),
        'max_retries' => (int) env('AI_MAX_RETRIES', 2),
        'chunk_max_chars' => (int) env('AI_CHUNK_MAX_CHARS', 6000),
        'chunk_overlap_lines' => (int) env('AI_CHUNK_OVERLAP_LINES', 3),
    ],

    'budget' => [
        'daily_request_limit' => (int) env('AI_DAILY_REQUEST_LIMIT', 100),
        'daily_token_limit' => (int) env('AI_DAILY_TOKEN_LIMIT', 250000),
    ],

    'supported_currencies' => [
        'IDR',
        'USD',
        'SGD',
        'EUR',
        'GBP',
        'JPY',
        'MYR',
        'AUD',
        'THB',
        'HKD',
        'CAD',
        'CHF',
        'CNY',
        'KRW',
    ],

    'currency_aliases' => [
        'RP' => 'IDR',
        'RP.' => 'IDR',
        'US$' => 'USD',
        '$' => 'USD',
        'S$' => 'SGD',
        '€' => 'EUR',
        '£' => 'GBP',
        '¥' => 'JPY',
        'JP¥' => 'JPY',
        'CN¥' => 'CNY',
        'RMB' => 'CNY',
        'RM' => 'MYR',
        'A$' => 'AUD',
        '฿' => 'THB',
        'HK$' => 'HKD',
        'C$' => 'CAD',
        'SFR' => 'CHF',
        'SFR.' => 'CHF',
        '₩' => 'KRW',
    ],

    'ambiguous_currency_symbols' => ['¥', '$'],
];
